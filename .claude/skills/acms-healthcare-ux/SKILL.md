---
name: acms-healthcare-ux
description: UX standards for the AduMed / ACMS medical information and appointment scheduling system (Laravel, Supabase, Vue.js). Covers WCAG 2.2 AA accessibility, calm patient-safe language, clear outbreak warnings, appointment flows, and Data Privacy Act (RA 10173) reminders. Use when designing or reviewing UI, forms, validation messages, notifications, dashboards, or appointment screens.
---

# ACMS Healthcare UX

Standards for the web-based Medical Information and Appointment Scheduling System with Outbreak Warning for Adamson University. Users are students, faculty and staff booking visits, and clinic personnel managing records and schedules.

This skill governs usability, accessibility, wording and privacy in the interface. It does not set branding. Follow the project's existing colors, fonts and components. If none exist, ask before inventing a visual identity.

## Principles

1. Accessibility is part of patient safety. Target WCAG 2.2 Level AA.
2. Calm, specific language. Say what happened and what to do next.
3. Urgent information must still be unmistakable. Calm never means vague.
4. Health data is sensitive personal information. Show the minimum, to the right role, and never leak it into URLs, page titles, toasts or logs.

## Must do

1. Contrast: 4.5:1 for normal text, 3:1 for large text and for UI component borders and icons.
2. Visible focus on every interactive element (3px outline, 2px offset).
3. Everything works by keyboard. No keyboard traps. Escape closes dialogs.
4. Touch targets at least 44x44px (stricter than the WCAG 2.2 AA minimum of 24x24px, chosen for phones).
5. Every input has a visible, associated label. Placeholder is a hint only.
6. Status is never shown by color alone. Pair color with text or an icon.
7. Use native elements first: button, a, input, select, label, fieldset, dialog, table.
8. Every image has alt text, or alt="" if decorative. Icon-only buttons have an accessible name.
9. Respect prefers-reduced-motion. No auto-playing motion. Keep transitions short and functional.
10. Page language is set (lang="en"). Mark Filipino passages with lang="tl" if added.

## Never do

1. Remove focus outlines without a replacement.
2. Build buttons or checkboxes from div or span when a native element exists.
3. Put patient names, diagnoses, student numbers or appointment reasons in URLs, query strings, page titles, browser tab text, toast messages or console logs.
4. Use a plain link (GET) for delete or cancel actions. Use a button that sends POST or DELETE with CSRF protection and a confirmation step.
5. Show a technical error, stack trace, SQL or Supabase error text to users.
6. Promise things the system cannot guarantee, such as "Your data is safe", unless the code path actually knows it.
7. Disable the browser zoom or lock orientation.
8. Hide required information inside hover-only tooltips.

## Vue patterns

Labels and errors:

```vue
<template>
  <div class="field">
    <label :for="id">{{ label }} <span v-if="required" aria-hidden="true">*</span></label>
    <input
      :id="id"
      v-model="model"
      :required="required"
      :aria-invalid="error ? 'true' : 'false'"
      :aria-describedby="error ? `${id}-error` : hint ? `${id}-hint` : undefined"
    />
    <p v-if="hint && !error" :id="`${id}-hint`" class="hint">{{ hint }}</p>
    <p v-if="error" :id="`${id}-error`" class="field-error">{{ error }}</p>
  </div>
</template>
```

Form error summary (focus it after a failed submit so keyboard and screen reader users land on it):

```vue
<div v-if="errors.length" ref="summary" tabindex="-1" role="alert" class="error-summary">
  <h2>Please check the following</h2>
  <ul>
    <li v-for="e in errors" :key="e.field">
      <a :href="`#${e.field}`">{{ e.message }}</a>
    </li>
  </ul>
</div>
```

Async results (saving, loading, booking confirmed) go in a polite live region:

```vue
<div role="status" aria-live="polite">{{ statusMessage }}</div>
```

Use role="alert" only for urgent messages that must interrupt, such as an outbreak warning or a failed save that loses data.

Dialogs: prefer the native `<dialog>` element or a well-tested accessible modal. Move focus into the dialog on open, trap focus inside, restore focus to the trigger on close.

Focus styles:

```css
:focus-visible {
  outline: 3px solid #0066CC;
  outline-offset: 2px;
}
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: 0.01ms !important;
    transition-duration: 0.01ms !important;
  }
}
```

Verified contrast on white: #0066CC is 5.57:1, #212529 is 15.43:1, #6C757D is 4.69:1. Light grays such as #ADB5BD (2.07:1) fail and must not carry text.

## Laravel and Supabase notes

- Map Laravel validation responses (422) to field-level errors using the pattern above. Show a short summary plus a message beside each field.
- Translate server and Supabase errors into friendly messages in one place. Log the technical detail server-side only.
- Session expiry: tell the user their session ended and keep unsaved form content where possible.
- Role-based views: students see only their own records and appointments. Clinic staff see what their role needs. Enforce this on the server and with Supabase Row Level Security. The interface must also not render data the user should not see.
- Loading and empty states are required for lists, calendars and dashboards. An empty state says what is missing and what the user can do.

## Language

Replace alarming or blaming words. Be specific and give a next step.

| Avoid | Use instead |
|---|---|
| Error, Failed, Broken | We could not complete this, Not completed |
| Invalid | Please check, Please enter a valid ... |
| Denied, Forbidden | You do not have access to this section |
| Server down, 500 | We are having technical difficulties. Please try again shortly. |
| Fatal, Critical failure | Please contact the clinic or IT support |

Templates:

- Required field: "Please enter your full name."
- Bad format: "Please enter a date like 12/15/2026."
- Slot taken: "That time was just booked. Please choose another time."
- Not found: "We could not find this record. Please check the details or contact the clinic."
- System issue: "We are having technical difficulties. Please try again in a few minutes. If this continues, contact IT support." Add "Your changes were not saved" or "Your changes were saved" only when that is actually true.

## Urgent messages and outbreak warnings

Calm wording does not apply when health or safety is at stake. These must be direct, prominent and complete:

- Outbreak warnings and advisories
- Allergy, medication or contraindication alerts for clinic staff
- Appointment cancellations by the clinic, especially same day

Outbreak warning pattern:

1. Headline that names the condition or situation in plain words.
2. Who is affected and where (building, department, campus area).
3. What to do now (symptoms to watch for, who to contact, whether to avoid campus).
4. Date and time issued, and who issued it, with an "updated" time if revised.
5. Visual treatment: strong contrast, an icon, and the word "Health advisory" or "Outbreak warning". Never color alone.
6. Use role="alert" for a new warning that appears while the page is open. A warning that is part of the page when it loads is ordinary content with a clear heading.
7. Do not stack many alerts. Rank by severity and show the most important first.

Avoid panic language and speculation. State confirmed facts, what is not yet known, and where updates will appear.

## Appointment flow

- Show progress through steps (service, date, time, confirm) with current step announced to screen readers.
- Display dates unambiguously, for example "Mon, Nov 2, 2026" and times with AM/PM in Philippine time. Do not rely on numeric-only dates in confirmations.
- Disabled or unavailable slots state why ("Fully booked", "Clinic closed") and are not conveyed by color alone.
- The confirmation screen repeats service, date, time, location and how to reschedule or cancel. Offer a way to save the details (calendar file or printable view) that does not put health reasons in the file.
- Cancel and reschedule are easy to find and ask for confirmation before acting.
- Avoid putting the reason for visit in emails, SMS or notifications. Say "your clinic appointment" instead.

## Privacy reminders (Data Privacy Act of 2012, RA 10173)

Health information is sensitive personal information. In the UI:

- Tell users what is collected and why at the point of collection, in plain language, and link the privacy notice.
- Collect only what the feature needs. Do not add optional medical fields without a purpose.
- Where consent is required, use a clear, unticked checkbox with its own label. Do not bundle it with unrelated terms.
- Let users view their own information and make the path to a correction request obvious.
- Mask or truncate identifiers where full values are not needed.
- Provide a visible way to sign out, and time out idle sessions on shared computers.

This is a design reminder, not legal advice. Have the project's privacy requirements reviewed by the adviser or the university's data protection contact.

## Review checklist

Before calling a screen done:

- [ ] Keyboard only: reach, operate and leave every control; focus order matches reading order
- [ ] Visible focus on every control
- [ ] Contrast checked for text, borders and icons (browser dev tools or WebAIM checker)
- [ ] Zoom to 200% and width 320px: no horizontal scrolling, no lost content
- [ ] Labels, errors and hints are associated with inputs; error summary receives focus
- [ ] Screen reader pass (NVDA on Windows): headings, landmarks, form fields, dialogs
- [ ] No technical error text; messages say what to do next
- [ ] Urgent items are prominent and not color-only
- [ ] No health data in URLs, titles, toasts, emails or logs
- [ ] Empty, loading, error and unavailable states exist
- [ ] Reduced-motion setting respected
- [ ] Works on a phone-sized screen with 44px targets

Tools: axe DevTools, Lighthouse, WAVE, NVDA, WebAIM Contrast Checker.
