// Session/CSRF helpers matching this app's actual auth implementation:
// classic Laravel session cookies + a meta-tag CSRF token (no Sanctum, no
// API tokens — see load-tests/README.md for the investigation this is
// based on). k6's http module keeps a per-VU cookie jar automatically, so
// nothing here manages cookies manually.
//
// OPERATIONAL OBSERVATION, not a diagnosed root cause: against the currently
// deployed environment, an authenticated session does not remain recognized
// on a subsequent k6 iteration of the same VU, even though it reliably
// survives multiple sequential requests within a single iteration (verified
// in isolation), and even with k6's cookie jar bypassed in favor of manual
// cookie capture/resend, and with multi-second pacing between iterations.
// No specific component (Cloudflare, Render, Laravel, or anything else) has
// been identified as the cause — only the behavior itself is established.
// The practical consequence: every scenario logs in fresh each iteration
// rather than once per VU, and a CSRF token is re-scraped immediately
// before every mutating request rather than cached from login.
//
// Login/auth traffic is tracked via authMetrics below, separately from each
// scenario's own business-operation metrics, so authentication cost is
// never folded into booking/Master Schedule/triage response-time numbers.
import http from 'k6/http';
import { check } from 'k6';
import { Trend, Counter } from 'k6/metrics';
import { captureSignature } from './attribution.js';

export const authMetrics = {
  getCount: new Counter('auth_login_get_count'),
  postCount: new Counter('auth_login_post_count'),
  failures: new Counter('auth_login_failures'),
  postDuration: new Trend('auth_login_post_duration', true),
  // Status-code attribution for every token-scrape GET (login page,
  // post-login page, and the pre-booking CSRF refresh) — tagged by `label`
  // (matches the existing per-call label already used in check names below)
  // and `status`, so a status-code distribution per endpoint can be pulled
  // from the raw k6 JSON output without any new console logging.
  getStatus: new Counter('auth_get_status'),
  getDuration: new Trend('auth_get_duration', true),
  // Status-code attribution for the login POST specifically.
  postStatus: new Counter('auth_login_post_status'),
};

const CSRF_META_REGEX = /<meta name="csrf-token" content="([^"]+)">/;

export function extractCsrfToken(html) {
  const match = CSRF_META_REGEX.exec(html);
  return match ? match[1] : null;
}

function scrapeToken(baseUrl, path, label) {
  const res = http.get(`${baseUrl}${path}`);
  const tags = { label, status: String(res.status) };
  authMetrics.getStatus.add(1, tags);
  authMetrics.getDuration.add(res.timings.duration, tags);
  captureSignature('GET', path, res);
  const token = extractCsrfToken(res.body);
  check(token, { [`got csrf token (${label})`]: (t) => !!t });
  return { res, token };
}

/**
 * Fetches a fresh CSRF token from a lightweight authenticated page. Call
 * this immediately before every mutating (POST/PATCH/DELETE) request — see
 * the module-level note above for why a cached token doesn't survive reuse.
 */
export function refreshCsrfToken(baseUrl, path) {
  return scrapeToken(baseUrl, path, `refresh (${path})`).token;
}

/**
 * Logs a patient in via the actual /patient/login flow (student or employee
 * guard, chosen by digit count of idNumber, matching PatientLoginRequest).
 *
 * PatientAuthenticatedSessionController::store() returns Inertia::location(),
 * whose actual PHP implementation only emits the special 409 +
 * X-Inertia-Location response when the *incoming* request itself carries an
 * X-Inertia header (i.e. it's a mid-navigation Inertia XHR). A plain POST —
 * which is what this script sends, since there's no prior Inertia page
 * visit to react to — never sets that header, so Inertia::location() falls
 * through to a normal RedirectResponse. Confirmed directly against the live
 * Render deployment during smoke testing: a real curl/k6 POST here gets a
 * plain 302 to /student/home or /employee/home, not 409. Both are accepted
 * below in case that ever changes (e.g. a future client-side caller that
 * does send X-Inertia).
 *
 * Returns a fresh CSRF token scraped from a protected page after login,
 * since Laravel's session regenerate() on login also rotates the token —
 * the pre-login token is only valid for the login POST itself.
 *
 * @returns {{ok: boolean, csrfToken: string|null}}
 */
export function loginPatient(baseUrl, idNumber, password, homePath) {
  const { token: loginToken } = scrapeToken(baseUrl, '/patient/login', 'patient login page');
  authMetrics.getCount.add(1);

  const res = http.post(
    `${baseUrl}/patient/login`,
    `id_number=${String(idNumber)}&password=${password}`,
    {
      headers: {
        'X-CSRF-TOKEN': loginToken,
        'Content-Type': 'application/x-www-form-urlencoded'
      },
      redirects: 0
    }
  );
  authMetrics.postCount.add(1);
  authMetrics.postDuration.add(res.timings.duration);
  authMetrics.postStatus.add(1, { endpoint: 'patient_login', status: String(res.status) });
  captureSignature('POST', '/patient/login', res);

  const ok = res.status === 302 || res.status === 303 || res.status === 200 || (res.status === 409 && !!res.headers['X-Inertia-Location']);
  check(res, { 'patient login succeeded (200/302/303 redirect, or 409 + X-Inertia-Location)': () => ok });
  if (!ok) {
    authMetrics.failures.add(1);
    return { ok: false, csrfToken: null };
  }

  const { token: freshToken } = scrapeToken(baseUrl, homePath, 'post-login page');
  return { ok: true, csrfToken: freshToken };
}

/**
 * Logs a staff (web guard) user in via the standard Breeze /login flow —
 * a normal 302 redirect on success.
 *
 * @returns {{ok: boolean, csrfToken: string|null}}
 */
export function loginStaff(baseUrl, email, password, landingPath) {
  const { token: loginToken } = scrapeToken(baseUrl, '/login', 'staff login page');
  authMetrics.getCount.add(1);

  const res = http.post(
    `${baseUrl}/login`,
    { email, password },
    { headers: { 'X-CSRF-TOKEN': loginToken } }
  );
  authMetrics.postCount.add(1);
  authMetrics.postDuration.add(res.timings.duration);
  authMetrics.postStatus.add(1, { endpoint: 'staff_login', status: String(res.status) });

  const ok = res.status === 200 || res.status === 302;
  check(res, { 'staff login succeeded': () => ok });
  if (!ok) {
    authMetrics.failures.add(1);
    return { ok: false, csrfToken: null };
  }

  const { token: freshToken } = scrapeToken(baseUrl, landingPath, 'post-login staff page');
  return { ok: true, csrfToken: freshToken };
}
