# Master Schedule redesign: implementation plan

Page: `resources/js/Pages/ClinicStaff/ClinicMasterSchedule.vue` (Clinic Staff, Master Schedule).
Design source of truth: Figma file "ACMS Master Schedule Redesign", https://www.figma.com/design/9FoxqIDjycdU76VwLboLJF
Frames: 1 Pending (default), 2 Rejected tab, 3 Manage mode, 4 No pending requests. The Figma file already contains the owner's revisions. If the Figma tools are not available in your session, use the values in this document, which were read from that file.

Follow `PRODUCT.md` and the `acms-healthcare-ux` skill (WCAG 2.2 AA, no health data in URLs or toasts, calm wording). Work on a feature branch and open a PR. Do not change anything outside this scope.

## Scope

In scope: the five key-figure cards, the pending and rejected requests area, the Save and Cancel buttons in Manage mode, and the data those need.

Out of scope: the calendar grid itself, page header, sidebar, other modules, patient-side pages, and the behavior of approve, reject and reschedule (except recording who did it).

Approval of this plan is the go-ahead that `PRODUCT.md` asks for before creating a replacement component. Components replaced are listed under Part A.

## Part A. UI changes

### A1. Key-figure cards (five equal cards)

Replace `ScheduleMetrics.vue` and the old traffic card layout with five cards built on `Components/Analytics/MetricCard.vue`, in the same grid as the Outbreak dashboard: `grid gap-3 md:grid-cols-2 xl:grid-cols-5`. All five are the same size (140px high in Figma). Keep the Master Schedule colors and icons:

| Card | Bg | Border | Icon color | Icon | Note under value | Period chip |
|---|---|---|---|---|---|---|
| Pending Requests | #FFFBEB | #FCD34D | #B45309 | hourglass | Online queue | none |
| Upcoming Appointments | #EEF0FA | #8590D3 | #000080 | calendar | Soon | This Week |
| Rejected Requests | #FEF2F2 | #FCA5A5 | #B91C1C | no-symbol | Staff remarks | This Month |
| Approved Requests | #F0FDF4 | #86EFAC | #15803D | users | Confirmed | This Month |
| Clinic Traffic Status | per status (existing colors) | per status | per status | users | Branch and last updated time | Live |

Implementation notes:
- `MetricGlyph.vue` has no hourglass, calendar or no-symbol. Add those three (outline, stroke width 1 on a 24 viewBox, scaled to the glyph box, about 22 percent opacity). `users` already exists.
- Add an optional `period?: string` prop to `MetricCard` that renders a small pill at the top right (white bg, card border color, clock icon, 11px semibold, text #334155). When the prop is absent the card must render exactly as today, so the Outbreak and Inventory dashboards do not change. Add a test for that.
- Figma uses text color #565A7A for label, value and note (MetricCard uses #6e7191, about 4.2:1 on the lavender card, which fails 4.5:1). Add an optional prop for the ink color, default unchanged, and pass #565A7A on this page only.
- Restyle `ClinicTrafficStatusCard.vue` to the same card size and layout (label row with chip, value at 32px, footer with note and the View branch or Change status button). Keep all its logic: status dropdown, `canManage`, branch toggle, Saving state, polling, the no-status fallback card.
- The info icon beside each label stays (source and definition). Update each definition text to match Part B.

### A2. One right-hand panel with a toggle

New component `RequestsPanel.vue` replaces `PendingRequestsSidebar.vue` and `RejectedRequestsList.vue` on this page. Reason: those are two separate stacked cards with their own max height, so they cannot share one card or one height. Keep the sidebar's props and emits (`pendingRequests`, `approvingId`, `canOfferSlot`, `canManage`, `approve`, `reject`, `reschedule`, the view-only hint and the disabled tooltips). Remove the two old components only if nothing else uses them, and update `PendingRequestsSidebar.test.ts` to cover the new component.

Layout:
- Same grid as today (`lg:grid-cols-3`: calendar 2 columns, panel 1 column). The panel is the same height as the calendar card. Use `h-full`, `min-h-0` and `overflow-y-auto` on the list so it scrolls inside the card and never grows the card.
- Segmented toggle at the top, Pending selected by default. No icons on the tabs. The Pending tab shows a count badge (amber, #FEF3C7 bg, #92400E text). The Rejected tab has no count badge. Each tab is 44px high and is a real button with `aria-pressed` or tab roles, keyboard operable.
- Section header: title and subtitle on the left, count pill on the right. Pending: "Pending Online Requests", "From patient portal (live data)", pill "N waiting". Rejected: "Rejected Requests", pill "N this month" (the Figma pill still says "N today"; use "N this month"), subtitle "Rejected this month. These patients were notified with the staff remark."
- List rows are flat with a 1px #E2E8F0 divider, not cards inside a card. A soft white fade at the bottom edge when more rows are below is nice to have.

Pending row (per request):
- Line 1: patient name (bold) left, appointment date and time right.
- Line 2: ID number, then branch.
- Line 3: service (use `appointmentTypeLabel()` from `appointmentTypeLabels.ts`), then "Requested" with the date and time the request was made (new, see Part B).
- Remove the "WEB PORTAL REQUEST" label and the PENDING status pill.
- Buttons, 40px high, 13px bold, 8px radius: Approve (bg #047857, white text), Reschedule (bg #F9F9F9, border #666666, text #6C6C6C), Reject (bg #FFF1F2, border #FECDD3, text #BE123C). Disabled states and tooltips stay as they are.

Rejected row:
- Line 1: patient name and appointment date and time.
- Remark box: bg #FBFBFB, no border, small caps label "Staff remark" in #424242, remark text #5E5E5E (neutral gray, no red).
- New line: "Rejected by <staff name>". Staff side only. Hide the line when the name is unknown.

Empty state (no pending): circle 56px with fill #FFFBEB and no border, hourglass icon #B45309, text "There are no pending online requests at the moment.", secondary text "New requests from the patient portal will appear here."

### A3. Save and Cancel in Manage mode

File: `Components/WeeklyCalendarGrid.vue`. Move Save and Cancel from the far left under the grid to a right-aligned bar under the grid (`flex justify-end gap-2`), above the legend.
- Save: bg #047857, white text, label "Save changes", `min-h-[44px]`, keeps the saving spinner and disabled behavior.
- Cancel: white bg, border #CBD5E1, text #334155, `min-h-[44px]`.
- Manage Availability and Exit Manage stay brand blue (#0B5C8E). The calendar grid and legend are unchanged.

## Part B. Data changes

All of the period and field changes go through `app/Support/ClinicScheduleSnapshot.php`, which feeds both the first page load and the polling snapshot, so change it once. App timezone is Asia/Manila.

### B1. Card periods (so each chip tells the truth)

| Card | Today in code | New |
|---|---|---|
| Pending | all pending, any date | unchanged, no chip |
| Upcoming | today through today plus 7 days, cancelled excluded | Monday to Friday only (the bookable days): from today through this week's Friday, cancelled excluded. On Saturday and Sunday it counts the coming Monday to Friday, the same week the calendar shows (`getBusinessWeekStart`). |
| Rejected | rejected, `updated_at` is today (list and count) | rejected, `updated_at` in the current calendar month (list and count). The count keeps growing through the month and resets on the 1st. |
| Approved | all approved, no date limit | approved with `scheduled_at` in the current calendar month. Also keeps growing through the month and resets on the 1st. |
| Traffic | live | unchanged |

Keep branch scoping on every query. Add a feature test for each window, including the boundaries (Sunday night, the first and last day of the month).

### B2. Two fields on each request row

- Service: `appointment_type` is already in the payload; show it with `appointmentTypeLabel()`.
- Requested at: add `created_at` to `APPOINTMENT_FIELDS` in the snapshot and map it as an ISO 8601 string. Add both to the `RequestItem` TypeScript types in the page and the components.
- Do not show reason, chief complaint or notes on this panel. Service type only.

### B3. Who approved, rescheduled or rejected (staff only)

Today `Audit::record()` already logs the acting user for these actions, but the appointment row itself does not store it. Follow the existing `completed_by` pattern:
- New migration (model it on `2026_10_28_000002_add_completed_by_to_student_appointments.php`): nullable `approved_by`, `rejected_by`, `rescheduled_by`, foreign keys to `clinic_staff`, null on delete.
- `StudentAppointment`: add to `$fillable`, add three `belongsTo(ClinicStaff::class, ...)->withTrashed()` relations like `completedBy`.
- In `ClinicMasterScheduleApiController`, set the matching column to the current staff id in the same save that changes the status in approve, reject and reschedule. Leave `Audit::record()` calls as they are.
- What is recorded: the staff account that was logged in when the action happened (`auth()->user()->clinicStaff`). If there is no staff row for the user, store null.
- Snapshot: eager load the relation and send `rejected_by_name` on rejected rows. The Rejected tab shows "Rejected by <name>" on each row.
- Approved and rescheduled: stored in `approved_by` and `rescheduled_by` and visible in the existing Audit Log page, which already records the acting user. No new tab or list for them. If the Audit Log row does not show the patient or the acting staff name clearly enough, tell the owner before changing that page, because it is outside this scope.
- Patient privacy: these columns must never reach the patient side. `StudentAppointmentController::appointmentPayload()` and `PatientHomeController` build explicit payloads; confirm that, and add a test that fails if any `*_by` key appears in a patient page's props.
- Optional backfill for existing rows from `audit_logs` (action `appointment.rejected`, subject `StudentAppointment`, latest `user_id` mapped to a staff row). Best effort; leave null when unknown.

## Order of work

1. Data: migration, model, controller, snapshot windows, new fields, tests.
2. Cards: glyphs, `MetricCard` options, five cards, traffic card restyle.
3. `RequestsPanel` with toggle, rows, empty state, tests.
4. Save and Cancel bar.
5. QA: `npm run lint`, type check, Vitest, PHPUnit; keyboard-only pass; contrast check; compare against Figma frames at 1654px wide; a narrower laptop width (1280px) check; screenshot of each of the four frames for the PR.

Make one commit per step so each can be reviewed or reverted on its own.

## Decisions confirmed by the owner

1. Upcoming, "This Week": Monday to Friday only, because those are the only bookable slots.
2. Approved, "This Month": approved appointments scheduled in the current month.
3. Rejected, "This Month": the list, the count and the pill all use the current month, and the count keeps growing through the month, like Approved.
4. Who acted: record the logged-in staff account for approve, reject and reschedule. Show "Rejected by" on the Rejected tab. Approved and rescheduled are stored and visible in the Audit Log only.
