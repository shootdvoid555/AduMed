// Normal patient booking workload: repeatedly book distinct, non-colliding
// slots. See patient-booking-collision.js for the deliberate same-slot race
// test.
//
// DEVIATION FROM THE ORIGINAL "login once per VU, reuse across iterations"
// DESIGN — confirmed necessary by live smoke testing, not a design choice
// made lightly: against this Render+Cloudflare staging deployment, a
// patient session reliably survives multiple sequential requests WITHIN one
// k6 iteration (proven with an isolated test: login + 3 bookings in a
// single iteration all succeeded), but is NOT recognized as authenticated
// on the very next k6 ITERATION of the same VU — the following request
// gets redirected to /patient/login, even with k6's automatic per-VU
// cookie jar, even with cookies captured and resent manually (bypassing
// that jar entirely), even with multi-second pacing between iterations
// (ruling out Cloudflare rate-limiting/bot-detection timing as the cause).
// This narrows the cause to something about how session/cookie state
// carries across a k6 iteration boundary specifically against this target,
// not a script bug — worth the user's own follow-up investigation, flagged
// in load-tests/README.md.
//
// The workaround: each iteration performs its own login, then performs
// OPS_PER_ITERATION booking operations under that one session before the
// iteration ends. This amortizes login cost across multiple measured
// business operations — since session state reliably survives multiple
// sequential requests within one iteration (proven in isolation), this is
// the most honest way this deployment allows separating "authentication
// establishment cost" from "authenticated business-operation cost" without
// changing the application. Login's own request timing is never passed to
// classify()/metrics below, so it never counts toward booking response time.
import http from 'k6/http';
import { check, sleep } from 'k6';
import { BASE_URL, PATIENT_PASSWORD, NURSE_BRANCH, VUS, DURATION } from '../lib/config.js';
import { loginPatient, refreshCsrfToken } from '../lib/auth.js';
import { makeWorkflowMetrics, classify } from '../lib/checks.js';

const pool = JSON.parse(open('../data/pool.json'));
const metrics = makeWorkflowMetrics('booking');

const OPS_PER_ITERATION = parseInt(__ENV.OPS_PER_ITERATION || '5', 10);

export const options = {
  scenarios: {
    booking: {
      executor: 'constant-vus',
      vus: VUS,
      duration: DURATION,
    },
  },
};

function login() {
  const patientNumber = pool.patient_numbers[(__VU - 1) % pool.patient_numbers.length];
  const result = loginPatient(BASE_URL, patientNumber, PATIENT_PASSWORD, '/student/home');
  return { ...result, patientNumber };
}

// Unique-by-construction: (VU, iteration, op-within-iteration) maps to a
// distinct minute offset, so no two requests in a single run target the
// same scheduled_at — this is generation, not indexing into a bounded pool,
// so there's no reuse/exhaustion concern for the normal workload.
function uniqueFutureTimestamp(opIndex) {
  const offsetMinutes = (__VU - 1) * 1000000 + __ITER * OPS_PER_ITERATION + opIndex;
  const at = new Date(Date.now() + (3 * 24 * 60 + offsetMinutes) * 60000);
  return at.toISOString();
}

function bookOnce(s, opIndex) {
  const scheduledAt = uniqueFutureTimestamp(opIndex);
  // Unique per request — used to positively identify this exact booking in
  // the business check below without any timezone-sensitive date matching.
  // (scheduled_at itself can't be compared as a string: the app stores/
  // displays it in Asia/Manila while this script sends UTC ISO timestamps,
  // confirmed via live smoke testing to shift the value on read-back.)
  const marker = `k6-booking-${__VU}-${__ITER}-${opIndex}-${Date.now()}`;

  // A cached token doesn't survive reuse against this live app (see
  // auth.js) — fetch a fresh one from the actual booking page every
  // operation, same as a real page load before a real form submit.
  const csrfToken = refreshCsrfToken(BASE_URL, '/student/appointments');

  const bookingRes = http.post(
    `${BASE_URL}/student/appointments`,
    {
      full_name: `LoadTest Patient ${s.patientNumber}`,
      id_number: String(s.patientNumber),
      scheduled_at: scheduledAt,
      appointment_type: 'General',
      clinic_branch: NURSE_BRANCH,
      reason: marker,
    },
    { headers: { 'X-CSRF-TOKEN': csrfToken }, redirects: 0 }
  );

  // A redirect to /patient/login is also technically a 302 — status alone
  // isn't proof of success, the target matters (confirmed necessary by live
  // testing: an unauthenticated request to this route also 302s, to login).
  const httpOk = (bookingRes.status === 302 || bookingRes.status === 303)
    && !!bookingRes.headers['Location']
    && !bookingRes.headers['Location'].includes('/login');
  check(bookingRes, { 'booking returned a redirect to appointments (not login/500/422)': () => httpOk });

  // Business-level check: confirm a pending appointment carrying this exact
  // marker actually exists. A plain GET (no X-Inertia header) returns the
  // full HTML page with props embedded in the root element's `data-page`
  // attribute — used here instead of an Inertia partial-reload GET, since
  // the latter needs the correct X-Inertia-Version to avoid a 409
  // forced-reload response (confirmed empty-bodied against live staging),
  // and this script has no reliable way to know that version.
  let businessOk = false;
  if (httpOk) {
    const pageRes = http.get(`${BASE_URL}/student/appointments`);

    if (pageRes.status === 200) {
      try {
        const match = /data-page="([^"]+)"/.exec(pageRes.body);
        const decoded = match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&#039;/g, "'");
        const props = JSON.parse(decoded).props;
        businessOk = (props.appointments || []).some((a) => a.reason === marker && a.status === 'pending');
      } catch (e) {
        businessOk = false;
      }
    }
  }
  check(null, { 'booking business check: pending appointment actually created': () => businessOk });

  classify(bookingRes, metrics, businessOk, 409, [302, 303], { method: 'POST', path: '/student/appointments' });
}

// Test-methodology fix, not an application change: the 10-VU run showed
// iterations completing in ~92ms on a failed login with zero pacing, which
// under constant-vus means a VU retries immediately — 10 VUs sustained
// ~216 req/s of pure failed-login retries for the whole test window
// (verified: (7639 completed iterations - 20 successful) * 2 requests each
// ≈ 15,238, against a reported 15,498 total — over 98% of all traffic).
// That is an uncontrolled retry storm, not a paced 10-concurrent-patient
// workload. A short pause on every iteration, and a longer backoff
// specifically after a failed login, bounds request rate to roughly VUS
// requests/second regardless of failures, which is what "N concurrent
// users" should actually mean.
const ITERATION_PACE_SECONDS = parseFloat(__ENV.ITERATION_PACE_SECONDS || '1');
const LOGIN_FAILURE_BACKOFF_SECONDS = parseFloat(__ENV.LOGIN_FAILURE_BACKOFF_SECONDS || '5');

export default function () {
  const s = login();
  if (!s.ok) {
    sleep(LOGIN_FAILURE_BACKOFF_SECONDS);
    return;
  }

  for (let opIndex = 0; opIndex < OPS_PER_ITERATION; opIndex++) {
    bookOnce(s, opIndex);
  }

  sleep(ITERATION_PACE_SECONDS);
}
