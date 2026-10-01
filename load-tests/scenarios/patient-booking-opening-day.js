// Opening-day appointment-slot contention: models many patients arriving at
// roughly the same moment to compete for a small, newly opened batch of
// dental-appointment slots — NOT the sustained repeated-booking throughput
// scenario that patient-booking.js measures. Left as a separate scenario
// file rather than a rewrite of patient-booking.js: that script's "5
// bookings per iteration, looping for DURATION" shape is still the right
// tool for steady-state throughput, and the 1/5/10/15-VU baselines already
// recorded against it stay comparable only if it doesn't change underneath
// them. See patient-booking-collision.js for the separate deliberate
// same-slot-race correctness test — this scenario answers a different
// question (realistic contention across a *pool* of slots) and is not a
// substitute for it.
//
// Workflow per VU (matches the real patient flow, once, then the VU stops):
//   login -> patient home -> GET the availability calendar -> think ->
//   pick one of a small shared pool of newly opened slots -> submit ONE
//   booking -> read back the result -> done.
//
// Each VU runs the workflow exactly once (`per-vu-iterations`, iterations:
// 1) rather than looping — the point of opening day is "many patients show
// up once", not "one patient books repeatedly". This also sidesteps the
// session-persistence limitation documented in lib/auth.js: since nothing
// here spans more than one iteration, login-once-per-VU is authentic by
// construction, not a workaround.
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend, Counter } from 'k6/metrics';
import { BASE_URL, PATIENT_PASSWORD, NURSE_BRANCH, VUS } from '../lib/config.js';
import { loginPatient, refreshCsrfToken } from '../lib/auth.js';
import { captureSignature } from '../lib/attribution.js';

const pool = JSON.parse(open('../data/pool.json'));

// One real clinic day of availability = 4 canonical slot times
// (AVAILABILITY_TIMES in LoadTestSeeder). Defaulting the contended pool to
// exactly one seeded day's worth of slots models "a single new day just
// opened up", the actual unit the scheduling model opens availability in —
// not an arbitrary ratio. Override via SLOT_POOL_SIZE to spread contention
// across more of the seeded days (e.g. 8 = two days).
//
// Which day(s) are used is decided at runtime in setup() below, by reading
// live availability and skipping any seeded day this or a prior run has
// already booked into — not hardcoded to the first seeded date, so repeated
// runs stay reproducible instead of re-colliding with earlier runs' bookings.
const SLOT_TIMES = pool.availability_times; // ['09:00','11:00','13:00','15:00']
const SLOT_POOL_SIZE = parseInt(__ENV.SLOT_POOL_SIZE || String(SLOT_TIMES.length), 10);
const THINK_TIME_SECONDS = parseFloat(__ENV.THINK_TIME_SECONDS || '2');
const DAYS_NEEDED = Math.max(1, Math.ceil(SLOT_POOL_SIZE / SLOT_TIMES.length));

export const options = {
  scenarios: {
    opening_day: {
      executor: 'per-vu-iterations',
      vus: VUS,
      iterations: 1,
      maxDuration: __ENV.MAX_DURATION || '3m',
    },
  },
};

const metrics = {
  workflowsCompleted: new Counter('opening_day_workflows_completed'),
  duration: new Trend('opening_day_booking_duration', true),
  success: new Counter('opening_day_booking_success'),
  expectedSlotConflict: new Counter('opening_day_booking_expected_slot_conflict'),
  expectedSemesterConflict: new Counter('opening_day_booking_expected_semester_conflict'),
  unexpectedRedirect: new Counter('opening_day_booking_unexpected_redirect'),
  unexpected4xx: new Counter('opening_day_booking_unexpected_4xx'),
  unexpected5xx: new Counter('opening_day_booking_unexpected_5xx'),
  transportFailure: new Counter('opening_day_booking_transport_failure'),
  statusCount: new Counter('opening_day_booking_status'),
};

// `patientOffset` shifts which slice of the 150-seeded-patient pool this run
// uses — see setup() below for how it's derived from the selected fresh
// day, so a patient exhausted by an earlier run's booking (one dental
// appointment per semester, enforced by the app) isn't handed to a VU again.
function login(patientOffset) {
  const patientNumber = pool.patient_numbers[(patientOffset + __VU - 1) % pool.patient_numbers.length];
  const result = loginPatient(BASE_URL, patientNumber, PATIENT_PASSWORD, '/student/home');
  return { ...result, patientNumber };
}

// Runs once per test run (k6 setup stage, not per-VU): reads the real
// seeded availability — never mutates it — and picks the first seeded
// day(s) whose canonical slots are still completely unbooked. This is what
// makes repeated runs reproducible: each run consumes some of the pool by
// actually booking, so re-running against a hardcoded day would just
// re-collide with the previous run's leftovers. Throws (failing the run
// with a clear message) if the seeded pool has been exhausted — the fix
// there is reseeding via LoadTestSeeder, not inventing slots here.
export function setup() {
  const patientNumber = pool.patient_numbers[0];
  const { ok } = loginPatient(BASE_URL, patientNumber, PATIENT_PASSWORD, '/student/home');
  if (!ok) {
    throw new Error('setup: could not authenticate to read seeded availability');
  }

  const start = pool.availability_dates[0];
  const end = pool.availability_dates[pool.availability_dates.length - 1];
  const res = http.get(`${BASE_URL}/clinic/availabilities?start=${start}&end=${end}`);
  if (res.status !== 200) {
    throw new Error(`setup: availability lookup failed (status ${res.status})`);
  }

  const days = JSON.parse(res.body);
  const freshDates = days
    .filter((d) => d.is_open && SLOT_TIMES.every((t) => d.slots[t] && d.slots[t].open && d.slots[t].booked === 0))
    .map((d) => d.date);

  if (freshDates.length < DAYS_NEEDED) {
    throw new Error(
      `setup: only ${freshDates.length} fully-unbooked seeded day(s) available, need ${DAYS_NEEDED} for SLOT_POOL_SIZE=${SLOT_POOL_SIZE} — reseed load-test availability (LoadTestSeeder) or lower SLOT_POOL_SIZE`
    );
  }

  const openingSlots = [];
  for (const date of freshDates.slice(0, DAYS_NEEDED)) {
    for (const time of SLOT_TIMES) {
      if (openingSlots.length >= SLOT_POOL_SIZE) break;
      openingSlots.push(`${date}T${time}:00`);
    }
  }

  // Tie the patient segment to *which* fresh day got picked, not to time or
  // a run counter: dayIndex is that day's position in the full 30-day
  // seeded pool (0 the first time it's ever fresh, 1 once that day's been
  // consumed and selection has moved on, etc.), so it only advances when
  // the availability pool actually advances — deterministic and reproduced
  // by re-running setup() against the same DB state. The segment width is
  // VUS itself: "large enough for the VU count being tested" by
  // construction, and dayIndex * VUS wrapped modulo the pool size keeps the
  // offset in [0, patient_numbers.length) no matter how large dayIndex or
  // VUS get.
  const dayIndex = pool.availability_dates.indexOf(freshDates[0]);
  const patientOffset = (dayIndex * VUS) % pool.patient_numbers.length;

  console.log(
    `[opening-day setup] selected fresh day(s): ${freshDates.slice(0, DAYS_NEEDED).join(', ')} (${openingSlots.length} slot(s)); dayIndex=${dayIndex} patientOffset=${patientOffset}`
  );

  return { openingSlots, patientOffset };
}

// Realistic calendar read — not parsed for slot selection (selection uses
// the setup()-provided opening slots), just exercised and measured as the
// real "view the calendar" request a patient's browser would make.
function viewCalendar(openingSlots) {
  const start = openingSlots[0].slice(0, 10);
  const end = openingSlots[openingSlots.length - 1].slice(0, 10);
  const res = http.get(`${BASE_URL}/clinic/availabilities?start=${start}&end=${end}`);
  captureSignature('GET', '/clinic/availabilities', res);
  check(res, { 'availability calendar loaded': (r) => r.status === 200 });
}

function classifyBooking(bookingRes, businessOk, slotConflict, semesterConflict) {
  const statusTag = String(bookingRes.status);
  metrics.duration.add(bookingRes.timings.duration, { status: statusTag });

  let outcome;
  const isTransportFailure = bookingRes.status === 0;
  const isRedirect = bookingRes.status === 302 || bookingRes.status === 303;

  if (isTransportFailure) {
    outcome = 'transport_failure';
    metrics.transportFailure.add(1);
  } else if (isRedirect) {
    if (businessOk) {
      outcome = 'success';
      metrics.success.add(1);
    } else if (slotConflict) {
      outcome = 'expected_slot_conflict';
      metrics.expectedSlotConflict.add(1);
    } else if (semesterConflict) {
      outcome = 'expected_semester_conflict';
      metrics.expectedSemesterConflict.add(1);
    } else {
      // A redirect that is neither a confirmed success nor a recognized
      // "already booked" message — genuinely ambiguous, so it is not
      // silently folded into either bucket.
      outcome = 'unexpected_redirect';
      metrics.unexpectedRedirect.add(1);
    }
  } else if (bookingRes.status >= 400 && bookingRes.status < 500) {
    outcome = 'unexpected_4xx';
    metrics.unexpected4xx.add(1);
  } else if (bookingRes.status >= 500) {
    outcome = 'unexpected_5xx';
    metrics.unexpected5xx.add(1);
  } else {
    outcome = 'unexpected_other';
  }

  metrics.statusCount.add(1, { status: statusTag, outcome });
  return outcome;
}

function bookOne(s, openingSlots) {
  const scheduledAt = openingSlots[(__VU - 1) % openingSlots.length];
  const marker = `k6-opening-day-${__VU}-${Date.now()}`;

  const csrfToken = refreshCsrfToken(BASE_URL, '/student/appointments');

  const bookingRes = http.post(
    `${BASE_URL}/student/appointments`,
    {
      full_name: `LoadTest Patient ${s.patientNumber}`,
      id_number: String(s.patientNumber),
      scheduled_at: scheduledAt,
      appointment_type: 'Cleaning',
      clinic_branch: NURSE_BRANCH,
      reason: marker,
    },
    { headers: { 'X-CSRF-TOKEN': csrfToken }, redirects: 0 }
  );
  captureSignature('POST', '/student/appointments', bookingRes);

  let businessOk = false;
  let slotConflict = false;
  let semesterConflict = false;
  if (bookingRes.status === 0) {
    // Transport failure — no point reading anything back.
  } else {
    const pageRes = http.get(`${BASE_URL}/student/appointments`);
    if (pageRes.status === 200) {
      try {
        const match = /data-page="([^"]+)"/.exec(pageRes.body);
        const decoded = match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&#039;/g, "'");
        // Two distinct, both-legitimate validation messages can land here:
        // the slot itself is taken (StudentAppointment::slotIsTaken), or
        // this patient already holds a dental appointment this semester
        // (the Cleaning/Pasta one-per-semester rule in
        // StoreStudentAppointmentRequest::withValidator). Neither is an
        // application failure, but they are reported separately since they
        // indicate different things about the run.
        const lower = decoded.toLowerCase();
        slotConflict = lower.includes('already booked');
        semesterConflict = lower.includes('already have a dental appointment');
        const props = JSON.parse(decoded).props;
        businessOk = (props.appointments || []).some((a) => a.reason === marker && a.status === 'pending');
      } catch (e) {
        // Leave everything false — falls through to "unexpected redirect".
      }
    }
  }

  check(null, { 'opening-day booking: succeeded or a recognized conflict': () => businessOk || slotConflict || semesterConflict });

  return classifyBooking(bookingRes, businessOk, slotConflict, semesterConflict);
}

export default function (data) {
  const s = login(data.patientOffset);
  if (!s.ok) {
    // A failed login here means this simulated patient never got to
    // participate in the burst — nothing more to do this iteration.
    return;
  }
  sleep(THINK_TIME_SECONDS);

  viewCalendar(data.openingSlots);
  sleep(THINK_TIME_SECONDS);

  // Models "the patient looks at the open slots and picks one" — no request
  // of its own, just the think time before submitting.
  sleep(THINK_TIME_SECONDS);

  bookOne(s, data.openingSlots);
  metrics.workflowsCompleted.add(1);
}
