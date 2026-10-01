// Debug version: single user, verbose output, testing form-encoded login
import http from 'k6/http';
import { check } from 'k6';
import { BASE_URL, PATIENT_PASSWORD } from '../lib/config.js';

const pool = JSON.parse(open('../data/pool.json'));

const CSRF_META_REGEX = /<meta name="csrf-token" content="([^"]+)">/;

function extractCsrfToken(html) {
  const match = CSRF_META_REGEX.exec(html);
  return match ? match[1] : null;
}

export const options = {
  scenarios: {
    booking: {
      executor: 'constant-vus',
      vus: 1,
      duration: '10s',
    },
  },
};

export default function () {
  const patientNumber = pool.patient_numbers[0];
  console.log(`\n=== Debug test for patient ${patientNumber} ===`);

  // Step 1: Get login page to extract CSRF token
  console.log(`\n1. GET ${BASE_URL}/patient/login`);
  const loginPageRes = http.get(`${BASE_URL}/patient/login`);
  console.log(`   Status: ${loginPageRes.status}`);

  const csrfToken = extractCsrfToken(loginPageRes.body);
  console.log(`   CSRF Token: ${csrfToken ? csrfToken.substring(0, 10) + '...' : 'NOT FOUND'}`);

  if (!csrfToken) {
    console.log(`   ERROR: Could not extract CSRF token!`);
    return;
  }

  // Step 2: Login with form-encoded body
  console.log(`\n2. POST ${BASE_URL}/patient/login (form-encoded)`);
  const loginBody = `id_number=${patientNumber}&password=${PATIENT_PASSWORD}`;

  const loginRes = http.post(
    `${BASE_URL}/patient/login`,
    loginBody,
    {
      headers: {
        'X-CSRF-TOKEN': csrfToken,
        'Content-Type': 'application/x-www-form-urlencoded'
      },
      redirects: 0
    }
  );

  console.log(`   Status: ${loginRes.status}`);
  console.log(`   Location: ${loginRes.headers['Location'] || 'none'}`);
  console.log(`   Cookies count: ${Object.keys(loginRes.cookies).length}`);

  const loginOk = loginRes.status === 200 || loginRes.status === 302 || loginRes.status === 303;
  check(loginRes, { 'login succeeded (200/302/303)': () => loginOk });

  if (!loginOk) {
    console.log(`   Response body (first 500 chars): ${loginRes.body.substring(0, 500)}`);
    return;
  }

  // Step 3: Access student appointments to verify session
  console.log(`\n3. GET ${BASE_URL}/student/appointments`);
  const apptRes = http.get(`${BASE_URL}/student/appointments`);
  console.log(`   Status: ${apptRes.status}`);
  check(apptRes, { 'student appointments accessible after login': (r) => r.status === 200 });
}
