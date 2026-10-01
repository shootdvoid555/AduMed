// Clinical triage: retrieval (nurse, GET .../history) and submission
// (director, POST /clinical/consultation via the lock-guarded
// storeConsultation()/lockForCompletion() path). /clinical/dispense is
// deliberately excluded — it is not the thesis's "submission" metric.
import http from 'k6/http';
import { sleep } from 'k6';
import { BASE_URL, NURSE_EMAIL, NURSE_PASSWORD, DIRECTOR_EMAIL, DIRECTOR_PASSWORD, VUS, DURATION } from '../lib/config.js';
import { loginStaff, refreshCsrfToken } from '../lib/auth.js';
import { makeWorkflowMetrics, classify } from '../lib/checks.js';

const pool = JSON.parse(open('../data/pool.json'));

const retrievalMetrics = makeWorkflowMetrics('triage_history_retrieval');
const submissionMetrics = makeWorkflowMetrics('triage_consultation_submission');

export const options = {
  scenarios: {
    triage: {
      executor: 'constant-vus',
      vus: VUS,
      duration: DURATION,
    },
  },
};

function poolIndex(len) {
  return len === 0 ? -1 : ((__VU - 1) * 997 + __ITER) % len;
}

// Fresh login every call, not cached across iterations — confirmed
// necessary by live smoke testing (see patient-booking.js's header comment
// for the full explanation). Login's own timing is never passed to
// classify()/metrics below.
function loginNurse() {
  return loginStaff(BASE_URL, NURSE_EMAIL, NURSE_PASSWORD, '/clinical/triage');
}

function loginDirector() {
  return loginStaff(BASE_URL, DIRECTOR_EMAIL, DIRECTOR_PASSWORD, '/dashboard');
}

// A redirect-to-login auto-follows to a 200-status login page — status
// alone doesn't prove success, so this also confirms the final URL isn't
// the login page.
function isRealSuccess(res, expectedStatus) {
  return res.status === expectedStatus && !res.url.includes('/login');
}

function retrieveHistory() {
  const s = loginNurse();
  if (!s.ok) return false;

  // GET requests aren't CSRF-checked by Laravel — no token needed here.
  const patientNumber = pool.patient_numbers[poolIndex(pool.patient_numbers.length)];
  const res = http.get(`${BASE_URL}/clinical/patient/${patientNumber}/history`);
  classify(res, retrievalMetrics, isRealSuccess(res, 200));
  return true;
}

function submitConsultation() {
  const s = loginDirector();
  if (!s.ok) return false;

  const appts = pool.consultation_appointments;
  const entry = appts[poolIndex(appts.length)];
  if (!entry) return true;

  const csrfToken = refreshCsrfToken(BASE_URL, '/dashboard');

  const res = http.post(
    `${BASE_URL}/clinical/consultation`,
    JSON.stringify({
      student_id: entry.patient_number,
      appointment_id: entry.id,
      vitals: { blood_pressure: '120/80', temperature: 36.8 },
      nurse_remarks: 'k6 load test consultation',
      follow_up_plan: { requires_follow_up: false },
    }),
    { headers: { 'X-CSRF-TOKEN': csrfToken, 'Content-Type': 'application/json' } }
  );

  // 201 = first completion, 200 = idempotent "already completed" retry (a
  // legitimate outcome once a pool entry is reused, not a failure), 422 =
  // real validation/state mismatch — see lockForCompletion().
  let businessOk = false;
  if (res.status === 201 || res.status === 200) {
    try {
      const body = JSON.parse(res.body);
      businessOk = !!(body.data && body.data.status === 'completed');
    } catch (e) {
      businessOk = false;
    }
  }
  classify(res, submissionMetrics, businessOk, [422]);
  return true;
}

const ACTIONS = [retrieveHistory, submitConsultation];

// Same fix applied to patient-booking.js — a failed login must back off,
// not retry immediately, to avoid an uncontrolled request-rate amplification.
const LOGIN_FAILURE_BACKOFF_SECONDS = parseFloat(__ENV.LOGIN_FAILURE_BACKOFF_SECONDS || '5');

export default function () {
  const action = ACTIONS[poolIndex(ACTIONS.length)];
  const loggedIn = action();
  if (!loggedIn) {
    sleep(LOGIN_FAILURE_BACKOFF_SECONDS);
  }
}
