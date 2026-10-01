// Minimal attribution capture: records the response signature of the FIRST
// HTTP 429 and FIRST HTTP 503 seen per (method, path) combination — for
// spotting which layer (Cloudflare/Render/Laravel) generated a rejection,
// not for counting failures (checks.js/auth.js metrics already do that).
//
// Dedup is per-VU: k6 gives each VU an isolated JS runtime with no built-in
// mutable state shared across VUs (no Redis/external store used here), so
// this logs at most (VUs × endpoint/status combinations) lines total —
// never one line per failed request.
//
// Headers are allowlisted, not blocklisted, and anything matching a
// sensitivity pattern is dropped even if it would otherwise match the
// allowlist — so a stray header never needs to be anticipated by name.
const captured = new Set();

const SENSITIVE_HEADER_RE = /cookie|authoriz|token|csrf|secret|session/i;

function isSafeHeader(name) {
  const n = name.toLowerCase();
  if (SENSITIVE_HEADER_RE.test(n)) return false;
  return (
    n === 'server' ||
    n === 'retry-after' ||
    n === 'content-type' ||
    n === 'content-length' ||
    n.startsWith('cf-') ||
    n.startsWith('x-')
  );
}

/**
 * @param {string} method
 * @param {string} path path only (no query string) — pass the literal route
 *   path used to build the request, never a parsed/echoed URL.
 * @param {*} res k6 http Response
 */
export function captureSignature(method, path, res) {
  if (res.status !== 429 && res.status !== 503) return;

  const key = `${method} ${path} ${res.status}`;
  if (captured.has(key)) return;
  captured.add(key);

  const headers = {};
  for (const [name, value] of Object.entries(res.headers || {})) {
    if (isSafeHeader(name)) headers[name] = value;
  }

  const signature = {
    vu: __VU,
    method,
    path,
    status: res.status,
    duration_ms: Math.round(res.timings.duration),
    headers,
    body_snippet: res.body ? String(res.body).slice(0, 200) : null,
  };

  console.log(`[attribution] ${JSON.stringify(signature)}`);
}
