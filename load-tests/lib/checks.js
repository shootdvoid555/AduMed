// Shared per-workflow metrics so results are never collapsed into one
// meaningless overall average. Each scenario creates its own set via
// makeWorkflowMetrics(name) and classifies every response through
// classify() so state conflicts (e.g. 409 on a non-pending appointment)
// are counted separately from real HTTP/application failures.
import { Trend, Counter, Rate } from 'k6/metrics';
import { captureSignature } from './attribution.js';

export function makeWorkflowMetrics(name) {
  return {
    duration: new Trend(`${name}_duration`, true),
    success: new Counter(`${name}_success`),
    stateConflict: new Counter(`${name}_state_conflict`),
    httpFailure: new Counter(`${name}_http_failure`),
    businessCheckRate: new Rate(`${name}_business_check_rate`),
    // Status-code attribution — tagged by actual HTTP status and the same
    // outcome bucket classify() below assigns, so a status-code
    // distribution can be pulled from the raw k6 JSON output.
    statusCount: new Counter(`${name}_status`),
  };
}

/**
 * Classifies one response into exactly one bucket:
 *  - status in successStatuses (2xx by default, or an explicit list for
 *    redirect-based endpoints like booking's 302) -> success
 *  - status in conflictStatuses (409/422 etc.)     -> stateConflict (legitimate app-level conflict, not an error)
 *  - anything else                                 -> httpFailure (real HTTP/application/infrastructure failure)
 *
 * `businessCheckPassed` is recorded separately — a "successful" HTTP status
 * is not by itself proof the operation did what it claimed (e.g. booking
 * must be confirmed by the row actually existing).
 *
 * @param {number|number[]} conflictStatuses
 * @param {number[]|null} successStatuses explicit list, or null for the 2xx default
 * @param {{method: string, path: string}|null} endpoint if given, captures a
 *   one-time attribution signature on a 429/503 via captureSignature() —
 *   see lib/attribution.js. Optional so other classify() callers are unaffected.
 */
export function classify(res, metrics, businessCheckPassed, conflictStatuses = 409, successStatuses = null, endpoint = null) {
  const conflicts = Array.isArray(conflictStatuses) ? conflictStatuses : [conflictStatuses];
  const isSuccess = successStatuses
    ? successStatuses.includes(res.status)
    : res.status >= 200 && res.status < 300;

  if (endpoint) {
    captureSignature(endpoint.method, endpoint.path, res);
  }

  const statusTag = String(res.status);
  metrics.duration.add(res.timings.duration, { status: statusTag });

  let outcome;
  if (isSuccess) {
    outcome = 'success';
    metrics.success.add(1);
  } else if (conflicts.includes(res.status)) {
    outcome = 'state_conflict';
    metrics.stateConflict.add(1);
  } else {
    outcome = 'http_failure';
    metrics.httpFailure.add(1);
  }
  metrics.statusCount.add(1, { status: statusTag, outcome });

  if (businessCheckPassed !== undefined) {
    metrics.businessCheckRate.add(businessCheckPassed);
  }
}
