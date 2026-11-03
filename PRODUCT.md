# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Patients: students, faculty, and employees of Adamson University, who book, reschedule, and cancel clinic appointments, keep their records, and receive notifications. Patient screens are used on phones and desktops, and phone use matters most.

Clinic staff, who manage provider schedules and the clinic master schedule across branches, review appointment requests and reschedule offers, run clinical triage, track APE compliance, manage inventory, record clinical work such as dispensing medicine, and monitor outbreak analytics. Clinic staff use laptops, desktops, and tablets. Heavy phone refinement is not needed on staff screens.

Outbreak analytics and outbreak alerts are visible to clinic staff only. Patients never see them.

## Product Purpose

ACMS (AduMed) is a web-based medical information and appointment scheduling system with outbreak warning for the Adamson University clinic. Success means a patient can book and manage a visit quickly without confusion, clinic staff can run schedules, triage, records, and inventory with fewer mistakes, and an outbreak warning on the staff side is noticed and understood the first time it appears.

## Positioning

The Adamson University clinic's own system for appointments and medical information, with outbreak analytics built in for clinic staff.

## Operating Context

Capstone project built with Laravel, Vue.js, Tailwind CSS, and Supabase, deployed on Render. Changes are tested on the deployed server and shipped through feature branches and pull requests. The public landing page is at adamson-cms.me. A page inventory is at `docs/system-page-inventory.md`; use it to find the pages that belong to a module.

## Capabilities and Constraints

- The system is already built. Visual work is a refinement of the existing UI, not a redesign from scratch. Preserve the existing page structure, behavior, copy, routes, and permissions unless the user asks otherwise.
- Refinement is done one module at a time, and only the module named in the request. Priority modules: Landing Page; Clinical Triage (review first, change only real issues); Master Schedule, Physician Schedule, and Dentist Schedule; APE Compliance; Inventory (Dashboard, Items Record, Receive Stocks, Distribute Items); Administration (System Settings). All other modules are out of scope until the user names them.
- Reuse existing Vue components by default. Improve the look and hierarchy first through Tailwind classes, theme tokens, spacing, the type scale, and page layout.
- New components are allowed. Create one when the user asks for it. When an existing component is unfit or unusable for a need, say which one and why, propose a replacement, and wait for the user's go-ahead before creating it. When a component is replaced, update its usages and remove it only if nothing else uses it.
- Do not change application logic, data handling, authorization, or API behavior during visual work.
- Dashboard summary cards, status indicators, tables, and forms are intentional functional elements of a clinic system. Improve their hierarchy and clarity; do not remove them for being familiar patterns.
- The interface is English only.
- The acms-healthcare-ux skill overrides on accessibility, contrast, focus, touch targets, wording, and the staff outbreak alert pattern.

## Brand Commitments

The system must read at a glance as a university clinic: calm, trustworthy, clear, and simple. The goal is visually simple but appealing, with enough character to feel like ACMS and not a generic template. It must not look like a marketing site or a consumer wellness app. No heavy decoration, no showy motion, no effects that compete with content.

Fonts, binding: Newsreader for headings only, and Atkinson Hyperlegible Next for body text and all interface text. Do not use Inter.

Palette, binding: Ink #12263F, Clinic Blue #0B5C8E, Deep Blue #083F63, Sky #7CC4E8, Gold #F2A93B, Blue Tint #E6F1F8, Surface #F5F8FB, Slate #475569, Field #7A8CA3. Success, pending, and error colors stay exactly as the system uses them today; do not introduce new status colors.

Do not invent official Adamson University branding, logos, or color claims.

## Evidence on Hand

- The built codebase: Vue pages and components under `resources/js`.
- `docs/system-page-inventory.md`, a page inventory of the system.
- The live landing page at adamson-cms.me, including its copy, clinic photos, and CHS logo.
- A Figma design of the landing page in this palette and these fonts, used as the visual reference for the Landing Page module only.
- A prior accessibility and UX review of the appointment booking page.
- No usage data, user research, or testimonials have been supplied. Do not fabricate any.

## Product Principles

1. Hierarchy first. Each screen shows one clear primary action, grouped information, and quiet secondary content.
2. Refine what exists. Keep the structure users already know; change only what improves clarity.
3. Calm by default, direct when urgent. Everyday messages are gentle; staff outbreak alerts and safety alerts are plain, prominent, and complete.
4. Familiar over novel on task screens. Schedules, triage, records, and inventory favor known patterns and scanability.
5. Private and accessible by design. Health information stays out of URLs, titles, and toasts, and every screen works by keyboard and screen reader.

## Accessibility & Inclusion

Target WCAG 2.2 Level AA. Follow the acms-healthcare-ux skill: visible focus, contrast of at least 4.5:1 for normal text, 44px touch targets, labels on every input, status never shown by color alone, and respect for reduced-motion settings. Health data is sensitive personal information under the Data Privacy Act of 2012 (RA 10173); treat it accordingly in the interface.
