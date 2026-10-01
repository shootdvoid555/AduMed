// Deliberate same-slot collision test — kept entirely separate from the
// normal booking workload. Investigation found StudentAppointmentController
// ::store() has no DB::transaction()/QueryException handling, unlike
// acceptReschedule(). Concurrent bookings for the identical
// (clinic_branch, scheduled_at) can both pass the slotIsTaken() validation
// SELECT before either INSERT commits; the loser should hit the DB's
// partial unique index and surface as an uncaught 500 — this test exists to
// observe and report that behavior, not to hide it.
import http from 'k6/http';
import { check, sleep } from 'k6';
import { BASE_URL, PATIENT_PASSWORD, NURSE_BRANCH, VUS, DURATION } from '../lib/config.js';
import { loginPatient, refreshCsrfToken } from '../lib/auth.js';
import { makeWorkflowMetrics, classify } from '../lib/checks.js';

const pool = JSON.parse(open('../data/pool.json'));
const metrics = makeWorkflowMetrics('booking_collision');

export const options = {
  scenarios: {
    collision: {
      executor: 'constant-vus',
      vus: VUS,
      duration: DURATION,
    },
  },
};

// Rounded to the minute so VUs initialized within the same startup window
// agree on the exact target instant despite small init-time jitter.
function roundedTarget() {
  const at = new Date(Date.now() + 20 * 60000);
  at.setSeconds(0, 0);
  return at.toISOString();
}

const COLLISION_TARGET = roundedTarget();

// Fresh login every iteration, not cached across iterations — confirmed
// necessary by live smoke testing (see patient-booking.js's header comment
// for the full explanation). Login's own timing is never passed to
// classify()/metrics below.
function login() {
  const patientNumber = pool.patient_numbers[(__VU - 1) % pool.patient_numbers.length];
  const result = loginPatient(BASE_URL, patientNumber, PATIENT_PASSWORD, '/student/home');
  return { ...result, patientNumber };
}

// Same fix applied to patient-booking.js — a failed login must back off,
// not retry immediately, to avoid an uncontrolled request-rate amplification.
const LOGIN_FAILURE_BACKOFF_SECONDS = parseFloat(__ENV.LOGIN_FAILURE_BACKOFF_SECONDS || '5');

export default function () {
  const s = login();
  if (!s.ok) {
    sleep(LOGIN_FAILURE_BACKOFF_SECONDS);
    return;
  }

  const csrfToken = refreshCsrfToken(BASE_URL, '/student/appointments');

  const res = http.post(
    `${BASE_URL}/student/appointments`,
    {
      full_name: `LoadTest Patient ${s.patientNumber}`,
      id_number: String(s.patientNumber),
      scheduled_at: COLLISION_TARGET,
      appointment_type: 'General',
      clinic_branch: NURSE_BRANCH,
      reason: 'k6 collision test',
    },
    { headers: { 'X-CSRF-TOKEN': csrfToken }, redirects: 0 }
  );

  // A redirect to /patient/login is also technically a 302 — status alone
  // isn't proof of winning the slot, the target matters.
  const won = (res.status === 302 || res.status === 303)
    && !!res.headers['Location'] && !res.headers['Location'].includes('/login');

  // Every distinct outcome is meaningful evidence here, so nothing is
  // swallowed: won = this VU got the slot; 422 = validation rejected it
  // (slotIsTaken caught it pre-insert, the "handled" path); 500 = the
  // uncaught QueryException race this test exists to surface.
  check(res, {
    'collision: response is a win, 422 (validated reject), or 500 (uncaught race)': (r) =>
      won || [422, 500].includes(r.status),
  });

  // conflictStatus is 422 here (the validated/handled reject), successStatuses
  // is [302,303] (booking's actual success shape), so classify() buckets a
  // 500 into httpFailure — exactly where an uncaught race belongs.
  classify(res, metrics, won, /* conflictStatuses */ 422, [302, 303]);
}
