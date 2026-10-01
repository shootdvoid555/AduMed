// All environment-specific values come from k6 -e VAR=value flags (or the
// OS environment via `k6 run -e`), never hard-coded. See ../README.md for
// the full list and how each maps to seeded data from LoadTestSeeder.

export const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';

// Must match LoadTestSeeder::PATIENT_PASSWORD / PATIENT_NUMBER_START unless
// overridden identically on both sides.
export const PATIENT_PASSWORD = __ENV.PATIENT_PASSWORD || 'loadtest-password';

// Fixed accounts from ClinicStaffSeeder — never created by the load test.
export const NURSE_EMAIL = __ENV.NURSE_EMAIL || 'nurse@clinic.com';
export const NURSE_PASSWORD = __ENV.NURSE_PASSWORD || 'password';
export const DIRECTOR_EMAIL = __ENV.DIRECTOR_EMAIL || 'director@clinic.com';
export const DIRECTOR_PASSWORD = __ENV.DIRECTOR_PASSWORD || 'password';

export const NURSE_BRANCH = __ENV.NURSE_BRANCH || 'ST Clinic';

// k6 execution knobs — kept here so scenario files don't hard-code tiers.
export const VUS = parseInt(__ENV.VUS || '1', 10);
export const DURATION = __ENV.DURATION || '1m';
