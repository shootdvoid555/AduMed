// Nurse Master Schedule workload: snapshot retrieval, opening slots, and
// randomized (but state-aware) approve/reject/reschedule against the
// pre-seeded disjoint pending pools. Concurrency is deliberately small —
// see README for why 30+ concurrent nurse sessions would not reflect
// realistic usage (5 fixed staff accounts exist in this app).
import http from 'k6/http';
import { check, sleep } from 'k6';
import { BASE_URL, NURSE_EMAIL, NURSE_PASSWORD, NURSE_BRANCH, VUS, DURATION } from '../lib/config.js';
import { loginStaff, refreshCsrfToken } from '../lib/auth.js';
import { makeWorkflowMetrics, classify } from '../lib/checks.js';

const pool = JSON.parse(open('../data/pool.json'));

const snapshotMetrics = makeWorkflowMetrics('schedule_snapshot');
const openSlotMetrics = makeWorkflowMetrics('open_slots');
const approveMetrics = makeWorkflowMetrics('approve');
const rejectMetrics = makeWorkflowMetrics('reject');
const rescheduleMetrics = makeWorkflowMetrics('reschedule');

export const options = {
  scenarios: {
    nurse: {
      executor: 'constant-vus',
      vus: VUS,
      duration: DURATION,
    },
  },
};

// Fresh login every iteration, not cached across iterations — confirmed
// necessary by live smoke testing (see patient-booking.js's header comment
// for the full explanation: a session reliably survives multiple requests
// within one k6 iteration but is not recognized as authenticated on the
// next k6 iteration of the same VU, against this Render+Cloudflare target).
// Login's own timing is never passed to classify()/metrics below.
function login() {
  return loginStaff(BASE_URL, NURSE_EMAIL, NURSE_PASSWORD, '/clinic-master-schedule');
}

// A redirect-to-login GET/PATCH auto-follows to a 200-status login page —
// status alone doesn't prove success, so every check below also confirms
// the final URL isn't the login page.
function isRealSuccess(res, expectedStatus) {
  return res.status === expectedStatus && !res.url.includes('/login');
}

// Deterministic, reuse-tolerant index into a pool: repeats are expected once
// a run outlives the pre-seeded pool size, and land on an already-consumed
// row, which the app correctly answers with 409 — recorded as a state
// conflict, not a failure. No mid-run replenishment happens either way.
function poolIndex(len) {
  return len === 0 ? -1 : ((__VU - 1) * 997 + __ITER) % len;
}

function snapshot(csrfToken) {
  const res = http.get(`${BASE_URL}/clinic/schedule/snapshot?branch=${encodeURIComponent(NURSE_BRANCH)}`, {
    headers: { 'X-CSRF-TOKEN': csrfToken },
  });
  classify(res, snapshotMetrics, isRealSuccess(res, 200));
}

function openSlot(csrfToken) {
  // Target a date well past the pre-seeded availability window so this
  // exercises genuinely opening a new slot, not re-opening a seeded one.
  const dayOffset = 60 + poolIndex(1000);
  const date = new Date(Date.now() + dayOffset * 86400000).toISOString().slice(0, 10);

  const res = http.post(
    `${BASE_URL}/clinic/availabilities?branch=${encodeURIComponent(NURSE_BRANCH)}`,
    JSON.stringify({ date, is_open: true, slots: ['09:00'] }),
    { headers: { 'X-CSRF-TOKEN': csrfToken, 'Content-Type': 'application/json' } }
  );
  classify(res, openSlotMetrics, isRealSuccess(res, 200));
}

function approve(csrfToken) {
  const ids = pool.pending_appointment_ids.approve;
  const id = ids[poolIndex(ids.length)];
  if (id === undefined) return;

  const res = http.patch(`${BASE_URL}/clinic/appointments/${id}/approve`, null, {
    headers: { 'X-CSRF-TOKEN': csrfToken },
  });
  classify(res, approveMetrics, isRealSuccess(res, 200));
}

function reject(csrfToken) {
  const ids = pool.pending_appointment_ids.reject;
  const id = ids[poolIndex(ids.length)];
  if (id === undefined) return;

  const res = http.patch(
    `${BASE_URL}/clinic/appointments/${id}/reject`,
    JSON.stringify({ remark: 'k6 load test rejection' }),
    { headers: { 'X-CSRF-TOKEN': csrfToken, 'Content-Type': 'application/json' } }
  );
  classify(res, rejectMetrics, isRealSuccess(res, 200));
}

function reschedule(csrfToken) {
  const ids = pool.pending_appointment_ids.reschedule;
  const id = ids[poolIndex(ids.length)];
  if (id === undefined) return;

  const dateIdx = poolIndex(pool.availability_dates.length);
  const timeIdx = poolIndex(pool.availability_times.length);
  const proposed = `${pool.availability_dates[dateIdx]} ${pool.availability_times[timeIdx]}:00`;

  const res = http.patch(
    `${BASE_URL}/clinic/appointments/${id}/reschedule`,
    JSON.stringify({ remark: 'k6 load test reschedule', proposed_scheduled_at: proposed }),
    { headers: { 'X-CSRF-TOKEN': csrfToken, 'Content-Type': 'application/json' } }
  );
  // 409 (not pending) and 422 (target slot not open / just taken) are both
  // legitimate app-level conflicts here, not failures.
  classify(res, rescheduleMetrics, isRealSuccess(res, 200), [409, 422]);
}

const ACTIONS = [snapshot, openSlot, approve, reject, reschedule];

// Same fix applied to patient-booking.js — a failed login must back off,
// not retry immediately, to avoid an uncontrolled request-rate amplification.
const LOGIN_FAILURE_BACKOFF_SECONDS = parseFloat(__ENV.LOGIN_FAILURE_BACKOFF_SECONDS || '5');

export default function () {
  const s = login();
  if (!s.ok) {
    sleep(LOGIN_FAILURE_BACKOFF_SECONDS);
    return;
  }

  // A cached token doesn't survive reuse against this live app (see
  // auth.js) — refresh immediately before every action, mutating or not,
  // for consistency and simplicity.
  const csrfToken = refreshCsrfToken(BASE_URL, '/clinic-master-schedule');

  const action = ACTIONS[poolIndex(ACTIONS.length)];
  action(csrfToken);
}
