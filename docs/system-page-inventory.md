# AduMed — System Page Inventory & Implementation Audit

> **Audit type:** read-only source inspection (no code executed, no DB touched).
> **Audit date:** 2026-10-30 · **Branch:** `chore/docker-runtime-hardening` (HEAD `ca34a53`).
> **Working-tree caveat:** at audit time the following files had *uncommitted* modifications; this document describes the working-tree version. Files marked ⚠️UNCOMMITTED below are in this set:
> `ClinicMasterScheduleApiController.php`, `StudentAppointmentController.php`, `StoreStudentAppointmentRequest.php`, `Models/ClinicAvailability.php`, `Models/StudentAppointment.php`, `config/clinic.php`, `ApeDetailModal.vue`, `AddSymptomModal.vue`, `ConsultationForm.vue`, `DispenseMedicineForm.vue`, `SymptomSelector.vue`, `ConfirmDialog.vue`, `ReportFilterBar.vue`, `ClinicMasterSchedule.vue`, `Inventory/DistributeStocks.vue`, `Inventory/ItemsRecord.vue`, `Inventory/ReceiveStocks.vue`, `PatientRegistration.vue`, `Reports/{ApeCompliance,DispensationSummary,ExpiringMedicines,InventoryStatus}Report.vue`, `OutbreakSymptomEligibilitySection.vue`, `SchedulingScaffold.vue`, `routes/web.php`, plus tests.
>
> **Evidence convention:** `path:line` or `Class@method` citations. Claims that could not be confirmed from source are marked **NOT VERIFIED**; claims derived by reasoning over code (not executed) are marked **(inferred)**.

---

## Table of Contents
1. [Application Overview](#1-application-overview)
2. [Route and Role Inventory](#2-route-and-role-inventory)
3. [Page-by-Page Documentation](#3-page-by-page-documentation)
4. [Component and Implementation Inventory](#4-component-and-implementation-inventory)
5. [Constraints and Business Rules](#5-constraints-and-business-rules)
6. [Data and Dependency Mapping](#6-data-and-dependency-mapping)
7. [Cross-Page Comparison](#7-cross-page-comparison)
8. [UI/UX Consistency Findings](#8-uiux-consistency-findings)
9. [Technical Debt and Standardization Opportunities](#9-technical-debt-and-standardization-opportunities)
10. [Unverified Areas and Investigation Limitations](#10-unverified-areas-and-investigation-limitations)

---

## 1. Application Overview

### 1.1 Stack (from `composer.json` / `package.json`)
| Layer | Technology |
|---|---|
| Backend | PHP ^8.4, **Laravel ^13**, `inertiajs/inertia-laravel` ^2, Sanctum ^4, Ziggy ^2 (named routes in JS), Predis (Redis), `league/flysystem-aws-s3-v3` (S3 storage), `resend/resend-laravel` (mail) |
| Frontend | Vue ^3.4 + TypeScript, `@inertiajs/vue3` ^2, Tailwind 3 (+ `@tailwindcss/forms`), **ApexCharts** (`apexcharts` + `vue3-apexcharts`) — the only runtime npm dependencies |
| Build/test | Vite 8, vue-tsc, Vitest + `@vue/test-utils` + jsdom, Pest 4, Pint, ESLint/Prettier |
| DB | PostgreSQL in deployed envs (`DB_CONNECTION=pgsql` in `.env.example`); SQLite used locally/tests (raw SQL in controllers uses `||` concatenation and `CAST(... AS VARCHAR)`, portable across both) |
| Hosting | Docker + `render.yaml` (Render). No native cron: an external pinger hits `GET /internal/run-scheduled-tasks` with `X-Cron-Token` (`routes/web.php:548`) which runs `schedule:run` and launches a bounded detached queue drain (`App\Support\QueueDrain\QueueDrainLauncher`). |

### 1.2 Frontend bootstrap
- `resources/js/app.ts`: `createInertiaApp` resolves `./Pages/${name}.vue` via `import.meta.glob` (all pages lazily code-split). Title template `"{title} | AdU CMS"`. Inertia progress bar colour `#4B5563`. A single global `<ToastContainer />` is rendered beside the app as a Fragment, so toasts survive page visits.
- `useToast()` (`resources/js/composables/useToast.ts`) — module-scoped `ref<ToastItem[]>`; `success/error/warning/info(message, duration=4000)`. **Server flash messages are not bridged to toasts** (see §1.4).
- Ziggy's `route()` is used everywhere for URLs (no hard-coded paths in Vue).

### 1.3 Authentication guards and user populations
| Guard | Model | Who | Login page | Post-login landing |
|---|---|---|---|---|
| `web` | `User` (+ `ClinicStaff` 1:1 via `clinicStaff`) | Clinic personnel | `GET /login` (`Auth/Login.vue`) | `PermissionResolver::landingRouteName()` — first match in `Permission::LANDING_ROUTES` |
| `student` | `Student` | Students (9-digit number) | `GET /patient/login` (unified) | `student.appointments.index` (`bootstrap/app.php` `redirectUsersTo`) |
| `employee` | `Employee` | University employees (10-digit number) | `GET /patient/login` (unified) | `employee.appointments.index` |

Guest redirect (`bootstrap/app.php` `redirectGuestsTo`): `student/*` and `employee/*` URLs → `patient.login`; everything else → `login`.

### 1.4 Global web middleware (`bootstrap/app.php`)
Global: `trustProxies('*')`, `ForceHttps`, `AddSecurityHeaders`. Appended to the `web` group, in order:
1. `EnsureStaffIsActive` — logs out a `web` user whose `clinicStaff.is_active === false` (401 JSON or redirect to `login`).
2. `AuthenticateSession` — invalidates other sessions after a password change (all guards).
3. `HandleInertiaRequests` — shared props (below).
4. `AddLinkHeadersForPreloadedAssets`.
5. `TrackClinicStaffActivity` — writes `clinic_staff.last_seen_at` at most once per 60 s.

Aliases: `permission` → `EnsurePermission` (variadic, **any-of** semantics, `abort_unless(...,403)`), `profile.complete` → `EnsureProfileIsComplete`.

Exception rendering: outside `local`/`testing`, any `QueryException` becomes a generic `"Something went wrong. Please try again."` 500 (JSON when `expectsJson`). This is the user-visible symptom for any DB-constraint violation not pre-validated.

**Inertia shared props** (`app/Http/Middleware/HandleInertiaRequests.php@share`):
- `auth.user` (full model), `auth.staff` `{name, role_label, role, employee_id, clinic_branch, can_receive_stock}` — `can_receive_stock = clinic_branch === null || clinic_id === Clinic::mainBranchId()`.
- `auth.permissions` — effective permission keys (array).
- `auth.landingRoute` — route name.
- `staffPendingAppointments` — global `count()` of `student_appointments.status = 'pending'` (only for `web` guard; **not branch-scoped**), drives the sidebar unread dot.
- **No `flash` key is shared.** Controllers that `return back()->with('success', …)` produce no visible message unless the page passes the value as an explicit prop or calls `useToast()` itself.

### 1.5 Layouts
| Layout | Used by | Notes |
|---|---|---|
| `Layouts/ClinicPortalLayout.vue` | Base shell for every authenticated page (staff & patient) | Collapsible sidebar (desktop) + drawer (mobile, `lg:` breakpoint), user dropdown (`Profile` only if `profileHref` passed, `Log out` POST), unread dot on menu button, optional `header` slot. |
| `Layouts/ClinicStaffLayout.vue` | All `ClinicStaff/*` pages | Wraps ClinicPortalLayout. Builds the staff nav from `auth.permissions`; `mainBranchOnly` children hidden unless `can_receive_stock`; children whose parent is not permitted are **promoted to top level** (e.g. physician sees "Physician Schedule" without "Master Schedule"). Shows pending-appointments count. **Does not pass `profileHref`** → staff have no "Profile" entry in the dropdown on staff pages. |
| `Layouts/AuthenticatedLayout.vue` | Only `Profile/Edit.vue` | Breeze-derived; a **separate 3-item nav** (Dashboard, Clinical Triage, Odontogram, permission-filtered) — so on `/profile` staff lose their normal sidebar. Passes `profileHref`. |
| `Layouts/GuestLayout.vue` | `Auth/*`, `PatientAuth/*` | Minimal centred card. |
| (none) | `Welcome.vue`, `PrivacyPolicy.vue` | Use `SiteHeader`/`SiteFooter` + `Components/Landing/*`. |

Patient sidebar: `composables/usePatientNavigation.ts` — one definition for both patient types (route prefix `student.` / `employee.`): Home, Book Appointment, Appointment History, Notifications (with count), APE Compliance (only if `apeEligible`), Account. `usePatientLinks()` supplies `homeHref` (`*.home`) and `profileHref` (`*.account.edit`).

### 1.6 Background processing (`routes/console.php`)
| Schedule | Command / Job |
|---|---|
| `analytics:refresh` | `RefreshAnalyticsJob` — rebuilds analytics tables |
| `outbreak:analyze` | `ProcessOutbreakAnalysisJob` → `OutbreakThresholdExceededEvent` → `NotifyClinicAdminsOfOutbreak` |
| `appointments:send-reminders` | `SendAppointmentRemindersJob` |
| `appointments:expire-reschedule-offers` | `ExpireRescheduleOffersJob` |
| `appointments:mark-missed` | marks past approved appointments as missed |
| `queue:prune-failed --hours=168` | housekeeping |
Also `NotifySlotClosureCancellationsJob` (dispatched when an availability slot is closed). Details in module sections.

---

## 2. Route and Role Inventory

### 2.1 Roles and default permissions (`app/Support/Rbac/Role.php`, `Permission.php`)
Effective permissions = `Role::DEFAULT_PERMISSIONS[role]` with per-staff overrides from `clinic_staff_permissions` (`granted` true adds, false removes) — `App\Services\Rbac\PermissionResolver@resolveFor`. An inactive staff member (`is_active === false`) resolves to **no** permissions.

| Permission key (label) | Super Admin | Director | Nurse | Physician | Dentist |
|---|:-:|:-:|:-:|:-:|:-:|
| `overview` (Overview / Dashboard) | ✔ | ✔ | ✔ | | |
| `clinical_triage` | ✔ | ✔ | ✔ | | |
| `consultation_dispensing` | ✔ | ✔ | | ✔ | |
| `dispensing` | | | ✔ | | |
| `register_patient` | ✔ | ✔ | ✔ | | |
| `clinic_master_schedule` | ✔ | ✔ | ✔ | | |
| `clinic_master_schedule_branch_filter` | ✔ | ✔ | | | |
| `clinic_traffic_status` | ✔ | ✔ | ✔ | | |
| `clinic_traffic_status_manage` | ✔ | ✔ | ✔ | | |
| `physician_schedule` | ✔ | ✔ | ✔ | ✔ | |
| `dentist_schedule` | ✔ | ✔ | ✔ | | ✔ |
| `odontogram` | ✔ | ✔ | | | ✔ |
| `inventory` | ✔ | ✔ | ✔ | | |
| `staff_management` | ✔ | ✔ | | | |
| `patient_management` | ✔ | ✔ | | ✔ | ✔ |
| `system_settings` | ✔ | ✔ | | | |
| `clinic_management` (Clinic Branches) | ✔ | | | | |
| `ape_compliance` | ✔ | ✔ | | ✔ | |
| `reports` | ✔ | ✔ | ✔ | ✔ | ✔ |

There is no separate "Administrator portal": administration is the *Administration* section of the staff sidebar (Staff Management, System Settings), reachable by roles holding `staff_management` / `system_settings` / `clinic_management` (Super Admin, Director by default).

**Landing route priority** (`Permission::LANDING_ROUTES`): overview→`dashboard`; consultation_dispensing / clinical_triage→`clinical.triage.index`; odontogram→`clinic-staff.odontogram`; clinic_master_schedule→`clinic.master.schedule`; physician_schedule; dentist_schedule; inventory→`inventory.dashboard`; register_patient; staff_management; patient_management; system_settings; reports. Fallback `profile.edit`.

Branch scoping: `clinic_staff.clinic_branch` / `clinic_id`. `clinic_branch = null` ⇒ *global* staff (`ClinicStaff::isGlobal()`). "Main branch" = clinic named exactly `'ST Clinic'` (`Clinic::mainBranchId()`, hard-coded string). Seeded clinics: ST, SV, CS.

### 2.2 Full route table
174 route definitions (165 in `routes/web.php`, 9 in `routes/auth.php`) + framework `GET /up` health route. "Page" = Inertia component rendered; "JSON" = returns JSON; "→" = redirect response.

#### Public / infrastructure
| Method | URI | Name | Middleware | Handler | Renders |
|---|---|---|---|---|---|
| GET | `/` | — | — | closure | `Welcome` |
| GET | `/privacy-policy` | privacy-policy | — | closure | `PrivacyPolicy` |
| GET | `/internal/run-scheduled-tasks` | internal.run-scheduled-tasks | header token `X-Cron-Token` (`hash_equals`, 403 otherwise) | closure | JSON |

#### Staff authentication (`routes/auth.php`)
| Method | URI | Name | Middleware | Handler | Renders |
|---|---|---|---|---|---|
| GET | `/login` | login | guest | `AuthenticatedSessionController@create` | `Auth/Login` |
| POST | `/login` | — | guest | `AuthenticatedSessionController@store` | → landing |
| GET | `/verify-email` | verification.notice | auth | `EmailVerificationPromptController` | `Auth/VerifyEmail` |
| GET | `/verify-email/{id}/{hash}` | verification.verify | auth, signed, throttle:6,1 | `VerifyEmailController` | → |
| POST | `/email/verification-notification` | verification.send | auth, throttle:6,1 | `EmailVerificationNotificationController@store` | → |
| GET | `/confirm-password` | password.confirm | auth | `ConfirmablePasswordController@show` | `Auth/ConfirmPassword` |
| POST | `/confirm-password` | — | auth | `ConfirmablePasswordController@store` | → |
| PUT | `/password` | password.update | auth | `PasswordController@update` | → |
| POST | `/logout` | logout | auth | `AuthenticatedSessionController@destroy` | → |

#### Staff profile
| Method | URI | Name | Middleware | Handler | Renders |
|---|---|---|---|---|---|
| GET | `/profile` | profile.edit | auth | `ProfileController@edit` | `Profile/Edit` |
| PATCH | `/profile` | profile.update | auth | `ProfileController@update` | → |
| DELETE | `/profile` | profile.destroy | auth | `ProfileController@destroy` | → |

#### Dashboard & analytics (all `auth` + `permission:overview`)
| Method | URI | Name | Extra | Handler | Renders |
|---|---|---|---|---|---|
| GET | `/dashboard` | dashboard | | `ClinicStaffDashboardController` (invokable) | `ClinicStaff/Dashboard` |
| GET | `/dashboard/epidemic-curve` | dashboard.epidemic-curve | | `ClinicStaffDashboardController@epidemicCurve` | JSON |
| GET | `/dashboard/consultations-today` | dashboard.consultations-today | | `@consultationsTodayBreakdown` | JSON |
| POST | `/dashboard/outbreak-reviews` | dashboard.outbreak-reviews.store | | `OutbreakReviewController@store` | → |
| DELETE | `/dashboard/outbreak-reviews/{outbreak_review}` | dashboard.outbreak-reviews.destroy | | `OutbreakReviewController@destroy` | → |
| GET | `/dashboard/drill-through` | dashboard.drill-through.index | | `AnalyticsDrillThroughController@index` | `ClinicStaff/DrillThrough` |
| GET | `/dashboard/drill-through/export` | dashboard.drill-through.export | | `@export` | CSV download |
| GET | `/dashboard/drill-through/consultations/{consultation}/record` | dashboard.drill-through.record | + `permission:clinical_triage,consultation_dispensing`, `whereNumber` | `@record` | JSON |

#### Scheduling (staff)
| Method | URI | Name | Middleware | Handler | Renders |
|---|---|---|---|---|---|
| GET | `/clinic-master-schedule` | clinic.master.schedule | auth, permission:clinic_master_schedule | `ClinicStaffClinicMasterScheduleController` | `ClinicStaff/ClinicMasterSchedule` |
| GET | `/clinic/schedule/snapshot` | clinic.schedule.snapshot | auth, permission:clinic_master_schedule | `ClinicMasterScheduleApiController@scheduleSnapshot` | JSON (poll) |
| GET | `/clinic/traffic-status` | clinic.traffic-status.show | auth, permission:clinic_traffic_status,clinic_traffic_status_manage | `@trafficStatusSnapshot` | JSON (poll) |
| PATCH | `/clinic/traffic-status` | clinic.traffic-status.update | auth, permission:clinic_traffic_status_manage | `ClinicTrafficStatusController@update` | → |
| GET | `/clinic/availabilities` | clinic.availabilities.index | `auth:web,student,employee` | `@indexAvailabilities` | JSON |
| PATCH | `/clinic/appointments/{studentAppointment}/status` | clinic.appointments.status | auth:web, permission:clinic_master_schedule,physician_schedule,dentist_schedule | `@updateStatus` | → / JSON |
| PATCH | `/clinic/appointments/{studentAppointment}/approve` | clinic.appointments.approve | auth:web, permission:clinic_master_schedule | `@approve` | → |
| PATCH | `/clinic/appointments/{studentAppointment}/reject` | clinic.appointments.reject | same | `@reject` | → |
| PATCH | `/clinic/appointments/{studentAppointment}/reschedule` | clinic.appointments.reschedule | same | `@reschedule` | → |
| POST | `/clinic/availabilities` | clinic.availabilities.store | same | `@storeAvailability` | → |
| POST | `/clinic/availabilities/bulk` | clinic.availabilities.bulk | same | `@storeAvailabilityBulk` | → |
| DELETE | `/clinic/availabilities/{clinicAvailability}` | clinic.availabilities.destroy | same | `@destroyAvailability` | → |
| GET | `/physician/schedule` | physician.schedule | auth, permission:physician_schedule; defaults specialty=physician | `ProviderScheduleController@index` | `ClinicStaff/ProviderSchedule` |
| GET | `/physician/schedule/appointments` | physician.schedule.appointments | same | `@appointments` | JSON (poll) |
| GET | `/dentist/schedule` | dentist.schedule | auth, permission:dentist_schedule; specialty=dentist | `ProviderScheduleController@index` | `ClinicStaff/ProviderSchedule` |
| GET | `/dentist/schedule/appointments` | dentist.schedule.appointments | same | `@appointments` | JSON (poll) |

#### Clinical (`/clinical`, all `auth`)
| Method | URI | Name | Permission | Handler | Renders |
|---|---|---|---|---|---|
| GET | `/clinical/triage` | clinical.triage.index | clinical_triage,consultation_dispensing | `ClinicalTriageController@index` | `ClinicStaff/ClinicalTriage` |
| GET | `/clinical/patient/search` | clinical.patient.search | clinical_triage,consultation_dispensing,odontogram | `@searchPatient` | JSON |
| GET | `/clinical/patient/suggest` | clinical.patient.suggest | same | `@suggestPatients` | JSON |
| GET | `/clinical/patient/{patientId}/history` | clinical.patient.history | same | `@getMedicalHistory` | JSON |
| POST | `/clinical/consultation` | clinical.consultation.store | consultation_dispensing | `@storeConsultation` | → |
| GET | `/clinical/symptoms` | clinical.symptoms.index | clinical_triage,consultation_dispensing | `SymptomController@index` | JSON |
| POST | `/clinical/symptoms` | clinical.symptoms.store | same | `SymptomController@store` | JSON |
| GET | `/clinical/inventory/search` | clinical.inventory.search | dispensing,consultation_dispensing | `ClinicalTriageController@searchInventory` | JSON |
| POST | `/clinical/dispense` | clinical.dispense | same | `@dispense` | → |
| GET | `/clinical/patients/register` | clinical.patients.register | register_patient | `PatientRegistrationController@create` | `ClinicStaff/PatientRegistration` |
| POST | `/clinical/patients` | clinical.patients.store | register_patient | `@store` | → |
| POST | `/clinical/patients/quick` | clinical.patients.quick | register_patient | `@quickRegister` | → / JSON |
| POST | `/clinical/patients/import/students` | clinical.patients.import.students | register_patient | `@importStudents` | → |
| POST | `/clinical/patients/import/employees` | clinical.patients.import.employees | register_patient | `@importEmployees` | → |
| GET | `/clinical/patients/import/students/template` | clinical.patients.import.students.template | register_patient | `CsvTemplateController@students` | CSV |
| GET | `/clinical/patients/import/employees/template` | clinical.patients.import.employees.template | register_patient | `CsvTemplateController@employees` | CSV |
| GET | `/clinic-staff/odontogram` | clinic-staff.odontogram | odontogram | `OdontogramController@index` | `ClinicStaff/Odontogram` |
| POST | `/odontogram/record` | odontogram.record.store | odontogram | `OdontogramController@store` | → |

#### APE compliance — staff (`/ape-compliance`, `auth` + `permission:ape_compliance`)
| Method | URI | Name | Handler | Renders |
|---|---|---|---|---|
| GET | `/ape-compliance` | ape.compliance.index | `ClinicStaff\ApeComplianceController@index` | `ClinicStaff/ApeCompliance/Index` |
| GET | `/ape-compliance/{patientType}/{patientNumber}` | ape.compliance.show | `@show` | JSON (detail modal) |
| POST | `/ape-compliance/{apeRecord}/required-tests` | ape.compliance.required-tests.store | `@storeRequiredTest` | → |
| POST | `/ape-compliance/required-tests/{apeRequiredTest}/document` | ape.compliance.required-tests.document.store | `@uploadDocument` | → |
| PATCH | `/ape-compliance/required-tests/{apeRequiredTest}/review` | ape.compliance.required-tests.review | `@setReviewed` | → |
| PATCH | `/ape-compliance/{apeRecord}/remarks` | ape.compliance.remarks.update | `@updateRemarks` | → |
| POST | `/ape-compliance/{apeRecord}/clear` | ape.compliance.clear | `@clear` | → |
| GET | `/ape-compliance/documents/{apeDocument}/download` | ape.compliance.documents.download | `@downloadDocument` | file |
| DELETE | `/ape-compliance/documents/{apeDocument}` | ape.compliance.documents.destroy | `@deleteDocument` | → |

#### Inventory (`/inventory`, `auth` + `permission:inventory`)
| Method | URI | Name | Handler | Renders |
|---|---|---|---|---|
| GET | `/inventory/dashboard` | inventory.dashboard | `InventoryController@dashboard` | `ClinicStaff/Inventory/Dashboard` |
| GET | `/inventory/items` | inventory.items.index | `@itemsIndex` | `ClinicStaff/Inventory/ItemsRecord` |
| POST | `/inventory/items` | inventory.items.store | `@itemsStore` | → |
| PATCH | `/inventory/items/{item}` | inventory.items.update | `@itemsUpdate` | → |
| DELETE | `/inventory/items/{item}` | inventory.items.destroy | `@itemsDestroy` | → |
| GET | `/inventory/items/{item}/batches` | inventory.items.batches | `@itemBatches` | JSON |
| POST | `/inventory/items/import` | inventory.items.import | `@itemsImport` | → |
| GET | `/inventory/items/import/template` | inventory.items.import.template | `CsvTemplateController@inventoryItems` | CSV |
| GET | `/inventory/receive` | inventory.receive.index | `@receiveIndex` (main branch only) | `ClinicStaff/Inventory/ReceiveStocks` |
| POST | `/inventory/receive` | inventory.receive.store | `@receiveStore` (main branch only) | → |
| GET | `/inventory/distribute` | inventory.distribute.index | `@distributeIndex` | `ClinicStaff/Inventory/DistributeStocks` |
| POST | `/inventory/distribute` | inventory.distribute.store | `@distributeStore` | → |
| PATCH | `/inventory/transfers/{transfer}/confirm` | inventory.transfers.confirm | `@confirmTransfer` | → |

#### Administration
| Method | URI | Name | Middleware | Handler | Renders |
|---|---|---|---|---|---|
| GET | `/staff` | staff.management.index | auth, permission:staff_management | `StaffManagementController@index` | `ClinicStaff/StaffManagement/Index` |
| GET | `/staff/create` | staff.management.create | same | `@create` | `ClinicStaff/StaffManagement/Create` |
| POST | `/staff` | staff.management.store | same | `@store` | → |
| PATCH | `/staff/{clinicStaff}` | staff.management.update | same | `@update` | → |
| PATCH | `/staff/{clinicStaff}/permissions` | staff.management.permissions.update | same | `@updatePermissions` | → |
| PATCH | `/staff/{clinicStaff}/password` | staff.management.password.reset | same | `@resetPassword` | → |
| POST | `/clinics` | clinic.management.store | auth, permission:clinic_management | `ClinicManagementController@store` | → |
| PATCH | `/clinics/{clinic}` | clinic.management.update | same | `@update` | → |
| DELETE | `/clinics/{clinic}` | clinic.management.destroy | same | `@destroy` | → |
| GET | `/patients` | patient.management.index | auth, permission:patient_management | `PatientManagementController@index` | `ClinicStaff/PatientManagement/Index` |
| PATCH | `/patients/{type}/{id}` | patient.management.update | same | `@update` | → |
| PATCH | `/patients/{type}/{id}/password` | patient.management.password.reset | same | `@resetPassword` | → |
| POST | `/patients/{type}/{id}/activation-link` | patient.management.activation-link | same + throttle:6,1 | `@sendActivationLink` | → |
| GET | `/system-settings` | system.settings.edit | auth, permission:system_settings | `SystemSettingsController@edit` | `ClinicStaff/SystemSettings/Edit` |
| PATCH | `/system-settings` | system.settings.update | same | `@update` | → |
| POST | `/system-settings/academic-terms` | system.settings.academic-terms.store | same | `@storeAcademicTerm` | → |
| PATCH | `/system-settings/academic-terms/{academicTerm}` | system.settings.academic-terms.update | same | `@updateAcademicTerm` | → |
| POST | `/system-settings/academic-terms/{academicTerm}/periods` | system.settings.academic-terms.periods.store | same | `@storeAcademicPeriod` | → |
| DELETE | `/system-settings/academic-periods/{academicPeriod}` | system.settings.academic-periods.destroy | same | `@destroyAcademicPeriod` | → |
| GET | `/system-settings/symptoms` | system.settings.symptoms.index | same | `SymptomManagementController@index` | JSON |
| PATCH | `/system-settings/symptoms/{symptom}` | system.settings.symptoms.update | same | `@update` | → / JSON |
| PATCH | `/system-settings/symptoms/{symptom}/activate` | system.settings.symptoms.activate | same | `@activate` | → / JSON |
| PATCH | `/system-settings/symptoms/{symptom}/deactivate` | system.settings.symptoms.deactivate | same | `@deactivate` | → / JSON |
| GET | `/system-settings/outbreak-symptom-eligibility` | system.settings.outbreak-symptom-eligibility.index | same | `OutbreakSymptomEligibilityController@index` | JSON |
| PATCH | `/system-settings/outbreak-symptom-eligibility/{symptomKey}` | …outbreak-symptom-eligibility.update | same | `@update` | JSON |
| POST | `/system-settings/masterlist/preview` | system.settings.masterlist.preview | same | `MasterlistController@preview` | → (preview in props) |
| POST | `/system-settings/masterlist/commit` | system.settings.masterlist.commit | same | `@commit` | → |
| POST | `/system-settings/masterlist/unit` | system.settings.masterlist.unit.update | same | `@updateUnit` | → |
| POST | `/system-settings/masterlist/alias` | system.settings.masterlist.alias.store | same | `@storeAlias` | → |

#### Reports (`/reports`, `auth` + `permission:reports`; all `ReportController`, all render a page)
| GET URI | Name | Method | Page |
|---|---|---|---|
| `/reports` | reports.index | `index` | `ClinicStaff/Reports/ReportsIndex` |
| `/reports/disease-trend` | reports.disease-trend | `diseaseTrend` | `…/DiseaseTrendReport` |
| `/reports/outbreak-monitoring` | reports.outbreak-monitoring | `outbreakMonitoring` | `…/OutbreakMonitoringReport` |
| `/reports/patient-demographics` | reports.patient-demographics | `patientDemographics` | `…/PatientDemographicsReport` |
| `/reports/inventory-status` | reports.inventory-status | `inventoryStatus` | `…/InventoryStatusReport` |
| `/reports/dispensation-summary` | reports.dispensation-summary | `dispensationSummary` | `…/DispensationSummaryReport` |
| `/reports/expiring-medicines` | reports.expiring-medicines | `expiringMedicines` | `…/ExpiringMedicinesReport` |
| `/reports/foot-traffic` | reports.foot-traffic | `footTraffic` | `…/FootTrafficReport` |
| `/reports/ape-compliance` | reports.ape-compliance | `apeCompliance` | `…/ApeComplianceReport` |
| `/reports/provider-utilization` | reports.provider-utilization | `providerUtilization` | `…/ProviderUtilizationReport` |

#### Patient authentication & activation
| Method | URI | Name | Middleware | Handler | Renders |
|---|---|---|---|---|---|
| GET | `/patient/login` | patient.login | guest:student,employee | `PatientAuthenticatedSessionController@create` | `PatientAuth/Login` |
| POST | `/patient/login` | patient.login.store | guest:student,employee | `@store` | → |
| POST | `/patient/logout` | patient.logout | auth:student,employee | `@destroy` | → |
| GET | `/patient/activate/{type}/{id}` | patient.activate | guest:student,employee, signed, throttle:6,1 | `ActivateAccountController@create` | `Auth/ActivateAccount` |
| POST | `/patient/activate/{type}/{id}` | patient.activate.store | same | `@store` | → |
| GET | `/patient/forgot-password` | patient.password.request | guest:student,employee,web | `PatientForgotPasswordController@create` | `PatientAuth/ForgotPassword` |
| POST | `/patient/forgot-password` | patient.password.email | + throttle:6,1,patient-code-request | `@store` | → |
| GET | `/patient/forgot-password/verify` | patient.password.verify | + throttle:6,1 | `PatientPasswordResetVerificationController@create` | `PatientAuth/VerifyCode` |
| POST | `/patient/forgot-password/verify` | patient.password.verify.store | + throttle:6,1 | `@store` | → |
| POST | `/patient/forgot-password/resend` | patient.password.resend | + throttle:6,1 | `@resend` | → |
| GET | `/patient/forgot-password/reset` | patient.password.reset | + throttle:6,1 | `PatientNewPasswordController@create` | `PatientAuth/ResetPassword` |
| POST | `/patient/forgot-password/reset` | patient.password.reset.store | + throttle:6,1 | `@store` | → |

#### Patient portal — twinned under `/student/*` (guard `student`) and `/employee/*` (guard `employee`)
Each row exists twice: name prefix `student.` and `employee.`, identical handler. All except profile completion also require `profile.complete`.
| Method | URI suffix | Name suffix | Extra middleware | Handler | Renders |
|---|---|---|---|---|---|
| GET | `/profile/complete` | profile.complete | (no profile.complete) | `ProfileCompletionController@edit` | `Auth/CompleteProfile` |
| POST | `/profile/complete` | profile.complete.store | (no profile.complete) | `@update` | → |
| GET | `/home` | home | | `PatientHomeController@show` | `Patient/Home` |
| GET | `/clinic-traffic` | clinic-traffic | | `PatientHomeController@trafficStatus` | JSON (poll) |
| GET | `/account` | account.edit | | `PatientAccountController@edit` | `Patient/Account` |
| PATCH | `/account` | account.update | throttle:6,1,patient-contact-update | `@update` | → |
| POST | `/account/password/code` | account.password.code | throttle:6,1,patient-code-request | `@sendPasswordResetCode` | → |
| POST | `/account/password/code/resend` | account.password.code.resend | throttle:6,1,patient-code-request | `@resendPasswordResetCode` | → |
| POST | `/account/password/verify` | account.password.verify | throttle:6,1,patient-code-verify | `@verifyPasswordResetCode` | → |
| PUT | `/account/password` | account.password | | `@updatePassword` | → |
| PATCH | `/account/preferences` | account.preferences | | `@updatePreferences` | → |
| GET | `/appointments` | appointments.index | | `StudentAppointmentController@index` | `StudentAppointments/SchedulingScaffold` |
| GET | `/appointments/history` | appointments.history | | `@apiHistory` | `StudentAppointments/History` |
| POST | `/appointments` | appointments.store | throttle:6,1,appointment-booking | `@store` | → |
| PATCH | `/appointments/{studentAppointment}/cancel` | appointments.cancel | | `@cancel` | → |
| PATCH | `/appointments/{studentAppointment}/accept-reschedule` | appointments.accept-reschedule | | `@acceptReschedule` | → |
| PATCH | `/appointments/{studentAppointment}/decline-reschedule` | appointments.decline-reschedule | | `@declineReschedule` | → |
| GET | `/appointments/notifications` | appointments.notifications | | `@notifications` | `StudentAppointments/Notifications` |
| PATCH | `/appointments/{notification}/read-notification` | appointments.read-notification | | `@markNotificationRead` | → |
| GET | `/ape-compliance` | ape.compliance.index | | `Patient\ApeComplianceController@index` | `Patient/ApeCompliance` |
| POST | `/ape-compliance/required-tests/{apeRequiredTest}/document` | ape.compliance.document.store | | `@uploadDocument` | → |
| GET | `/ape-compliance/documents/{apeDocument}/download` | ape.compliance.document.download | | `@downloadDocument` | file |
| DELETE | `/ape-compliance/documents/{apeDocument}` | ape.compliance.document.destroy | | `@deleteDocument` | → |

(Rendered component names in the twinned table for `appointments.history` / `notifications` are from the scheduling audit in §3.3.)

### 2.3 Page ↔ role access summary
| Page | Super Admin | Director | Nurse | Physician | Dentist | Student | Employee |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| Dashboard / Drill-through | ✔ | ✔ | ✔ | | | | |
| Clinical Triage | ✔ | ✔ | ✔ (intake) | ✔ (consult) | | | |
| Odontogram | ✔ | ✔ | | | ✔ | | |
| Patient Registration | ✔ | ✔ | ✔ | | | | |
| Master Schedule | ✔ | ✔ | ✔ | | | | |
| Physician Schedule | ✔ | ✔ | ✔ | ✔ | | | |
| Dentist Schedule | ✔ | ✔ | ✔ | | ✔ | | |
| Inventory (Dashboard/Items/Distribute) | ✔ | ✔ | ✔ | | | | |
| Inventory › Receive | global or ST-branch holders of `inventory` | | | | | | |
| APE Compliance (staff) | ✔ | ✔ | | ✔ | | | |
| Patient Management | ✔ | ✔ | | ✔ | ✔ | | |
| Staff Management | ✔ | ✔ | | | | | |
| System Settings | ✔ | ✔ | | | | | |
| › Clinic Branches section | ✔ | | | | | | |
| Reports (all 10) | ✔ | ✔ | ✔ | ✔ | ✔ | | |
| Profile (staff) | all staff | | | | | | |
| Patient Home / Account / Booking / History / Notifications | | | | | | ✔ | ✔ |
| Patient APE Compliance | | | | | | student assistants only (see §3.3) | ✔ |
(Defaults only; per-staff overrides can change any staff column.)

---

## 3. Page-by-Page Documentation

Modules are documented in this order:

| § | Module | Pages |
|---|---|---|
| 3.1 | Public & Authentication | Welcome, PrivacyPolicy, Auth/Login, Auth/VerifyEmail, Auth/ConfirmPassword, PatientAuth/Login, ForgotPassword, VerifyCode, ResetPassword, Auth/ActivateAccount, Auth/CompleteProfile, Profile/Edit (+3 partials) |
| 3.2 | Patient Portal | Patient/Home, Patient/Account (booking/history/notifications in 3.3, APE in 3.5.9) |
| 3.3 | Appointments & Scheduling | StudentAppointments/SchedulingScaffold, History, Notifications; ClinicStaff/ClinicMasterSchedule; ClinicStaff/ProviderSchedule (physician + dentist) |
| 3.4 | Clinical | ClinicStaff/ClinicalTriage, Odontogram, PatientRegistration |
| 3.5 | Management, Administration & APE | StaffManagement/Index, Create, ManageStaffModal; PatientManagement/Index, ManagePatientModal; SystemSettings/Edit + 4 sections; ApeCompliance/Index; Patient/ApeCompliance |
| 3.6 | Inventory | Inventory/Dashboard, ItemsRecord, ReceiveStocks, DistributeStocks |
| 3.7 | Analytics & Reports | Dashboard, DrillThrough, Reports/ReportsIndex + 9 report pages |

Each page follows the template **A** Identification · **B** UI components · **C** Implementation technique · **D** Constraints & rules · **E** Data & dependencies · **F** UI/UX observations (letters are omitted where a section has nothing page-specific beyond the module's shared facts).

### 3.1 Public and Authentication module

**Environment notes**
- `composer.lock` pins `laravel/framework` v13.30.1 and `nesbot/carbon` 3.11.4.
- `resources/views/app.blade.php` includes Ziggy's `@routes`, and there is no `config/ziggy.php`. **Every route name and URI is therefore exposed to every page, including public ones.**

**Cross-cutting authentication findings (each verified against source unless marked)**

1. **Patient password-reset verification never expires.**
   - `now()->diffInMinutes($verifiedAt) > 15` appears at `PatientNewPasswordController.php:21,35` and `PatientAccountController.php:124`.
   - In Carbon 3, `diffInMinutes()` is signed by default (`vendor/nesbot/carbon/src/Carbon/Traits/Difference.php:391`, `$absolute = false`). Measured from `now()` to a past time it returns a negative number, so `> 15` is never true.
   - `tests/Feature/PatientPasswordResetTest.php` L263-276 sets `verified_at` 16 minutes in the past and asserts that the reset *succeeds*. The test therefore locks this behaviour in.
2. **Reset-verification session keys are never cleared.**
   - `PatientNewPasswordController.php:60` and `PatientAccountController.php:138` call `session()->forget('patient_password_reset.*')`.
   - `Arr::forget` has no wildcard support, so this removes nothing.
   - Combined with finding 1, one verified code lets that browser session reset the password again any number of times.
3. **Deactivated patients can still log in** (see §3.5.2). `PatientLoginRequest.php:57` performs a plain `attempt()` with no `is_active` check.
4. **Email uniqueness depends on letter case.**
   - `EmailHash::hash()` trims but does **not** lower-case (`app/Support/EmailHash.php:36-44`).
   - `PatientProfileSetup::profileRules()` checks uniqueness on the hash of the raw input, but `complete()` stores `Str::lower(email)` (L102). So `Juan@x.com` passes the check against an existing `juan@x.com` and is then saved as a duplicate.
   - Patient tables have no DB unique index on `email_hash`.
   - Knock-on effect: `PatientPasswordResetCodeService::findPatientByEmail` returns the Student first, so an Employee sharing the address can never reset.
   - Forgot-password and staff login are also case-sensitive.
   - `UpdatePatientContactRequest` and `ProfileUpdateRequest` *do* enforce `lowercase`, so the rule is inconsistent across forms.
5. **Plain `throttle:6,1` routes share one per-IP bucket.**
   - For guests, `ThrottleRequests::resolveRequestSignature` keys on `sha1(domain|ip)` only. These routes therefore share 6 requests per minute per IP: activate, verify/resend, reset, and email verification.
   - One normal forgot-password journey already uses about 4 hits.
   - No `RateLimiter::for()` definitions exist; the third throttle argument (e.g. `patient-code-request`) is only a key prefix.
6. **Staff login discards the intended URL.** `AuthenticatedSessionController@store` calls `session()->invalidate()` (L33) *before* `authenticate()` (L36), so `redirect()->intended()` (L47) never finds a deep link. As a side effect, a *failed* staff login also ends any patient session in that browser. The patient login has the same ordering.
7. **Failure messages are shown with success styling.** All `status` flashes render green, but the server also uses `status` for failures ("That activation link is no longer valid", "Your verification has expired", "We couldn't send a verification code", "That reschedule offer is no longer available"). No page in this module uses `useToast`.
8. **Reset-code input mismatch.**
   - Codes are 6 characters from `[A-Z0-9]`, compared with a case-sensitive `Hash::check` (`PatientPasswordResetCodeService::generateCode`).
   - `VerifyCode.vue` and `Patient/Account.vue` use `inputmode="numeric"`, so mobile users get a numeric keypad.
   - The code is upper-cased by rewriting `input.value` without updating the `v-model`, so lowercase typing probably fails (NOT VERIFIED at runtime).
9. **The staff Profile page is unreachable from navigation** (§1.5): `ClinicStaffLayout` passes no `profileHref`.
10. **Unused Breeze leftovers.**
    - No route uses the `verified` or `password.confirm` middleware, and `User` does not implement `MustVerifyEmail`. `VerifyEmail` and `ConfirmPassword` are reachable by URL but serve no purpose.
    - Their controllers hard-code `route('dashboard')`, which returns 403 for physicians and dentists.
11. **Inconsistent "already logged in" redirects.** `redirectUsersTo` sends patients to `{type}.appointments.index`, while login, activation and profile completion land on `{type}.home`.
12. **Placeholder content is live.**
    - `resources/js/data/privacyPolicyContent.ts` still has `[DD Month YYYY]` and DPO `[Name]`/`[dpo email address]`.
    - `resources/js/content/contact.ts` shows `[Confirm]` and `[Confirm opening hours]`.
    - The footer advertises "Health Monitoring and Outbreak Alerts", a service disabled in `content/landing.ts`.

#### 3.1.1 Landing page (`Welcome.vue`)
**A. Identification**
- `GET /`, served by an unnamed closure.
- Public, with no guest middleware.

**B. Components**
- `SiteHeader`: sticky; links to Home, Patient Login and Staff Login; mobile toggle with `aria-expanded`.
- Landing sections, in order: `Hero`, `HeroCarousel`, `Intro`, `About` (background video), `Audience`, `Services`, `ValueStrip`, `Steps`, `Privacy`, `Contact`.
- `SiteFooter`.
- Calls to action: "Book an Appointment" → `patient.login`; "Clinic Personnel Login" → `login`.

**C. Implementation**
- All content is static, from `content/landing.ts` and `contact.ts`. Media comes from a public Supabase bucket.
- `HeroCarousel`:
  - Images advance after 3000 ms; videos advance on their `ended` event.
  - A 6 s fallback timer catches stuck slides.
  - Pauses when the tab is hidden and respects `prefers-reduced-motion` via `useInView.prefersReducedMotion`.
- `AboutSection`: the video autoplays when scrolled into view (`useInView`) and falls back to a poster image.
- `Services` and `ValueStrip` hide items marked `enabled:false`.
- The Content-Security-Policy is report-only (`AddSecurityHeaders`).

**F. Observations**
- The header ignores login state, so logged-in users still see the login links.
- If the user pauses and then resumes the carousel, it auto-rotates even when reduced motion is set.
- The carousel has no live region.
- The About video's `play()` promise is not caught, and the video never pauses once off-screen.

#### 3.1.2 Privacy Policy (`PrivacyPolicy.vue`)
- `GET /privacy-policy` (`privacy-policy`).
- Content is the static `privacyPolicySections`, rendered with text interpolation (no `v-html`).
- Sticky table of contents on large screens only (`hidden lg:block`).
- Contains placeholder text: the effective date and the DPO contact details.
- The login pages say "By logging in, you agree…", but consent is never captured or stored.

#### 3.1.3 Staff Login (`Auth/Login.vue`)
**A. Identification**
- `GET`/`POST /login` → `AuthenticatedSessionController@create`/`store`, behind `guest`.
- `POST /logout` → `destroy`.

**B. Components**
- Email and password fields with a show/hide toggle (`aria-label`).
- A status line that is always green.
- No remember-me option and no forgot-password link. Staff cannot reset their own password; resets go through Staff Management.

**C. Implementation**
- `useForm({email,password})` → `form.post(route('login'))`. The password field is reset in `onFinish`.
- The submit button is `:disabled="form.processing"`.
- Backend (`App\Http\Requests\Auth\LoginRequest`):
  - Rules: `email required|string|email`, `password required|string`.
  - The account is looked up by `email_hash`.
  - `Auth::attemptWhen(…, $isActiveStaff)` makes inactive staff fail exactly like a wrong password.
  - Rate limit: 5 attempts per `lower(email)|ip`.
- `store()` logs out the `student` guard, invalidates the session, authenticates, regenerates the session, then redirects with `intended(landingRoute)`.

**F. Observations**
- `InputError` is not linked to its field (no `aria-describedby` or `aria-invalid`). This applies to every form in this module.
- The eye icon shows `eye-slash` while the password is hidden.

#### 3.1.4 Verify Email / Confirm Password (`Auth/VerifyEmail.vue`, `Auth/ConfirmPassword.vue`)
- Breeze leftovers that nothing uses (finding 10).
- Both use `useForm`.
- `VerifyEmail`:
  - Resends via `verification.send`, behind `throttle:6,1`.
  - Its copy says "Thanks for signing up!", but staff have no sign-up flow.
- `ConfirmPassword`:
  - Validates against `email_hash`, then sets `auth.password_confirmed_at`.
  - Its POST has no throttle.
- All three related controllers redirect to the hard-coded `route('dashboard')`.

#### 3.1.5 Patient Login (`PatientAuth/Login.vue`)
**A. Identification**
- `GET`/`POST /patient/login` → `PatientAuthenticatedSessionController`, behind `guest:student,employee`.
- One form serves both students (9 digits) and employees (10 digits).

**B. Components**
- ID field: `inputmode=numeric`, `pattern=\d{9,10}`, `maxlength=10`.
- Password field with a show/hide toggle.
- "Forgot your password?" is a plain `<a href>`, not an Inertia `Link`.

**C. Implementation**
- Backend (`PatientLoginRequest`):
  - Rules: `id_number required|integer|digits_between:9,10`, `password required`.
  - The guard is picked by length: 9 digits → `student`, otherwise `employee`.
  - Rate limit: 5 attempts per `id_number|ip`.
- On success: `Inertia::location('/{type}/home')`, a full page reload.
- `store()` logs out the `web` guard and invalidates the session first, so a failed patient login also ends a staff session in the same browser.
- **No `is_active` check.**
- Accounts with `must_change_password` can still log in; `EnsureProfileIsComplete` then forces them to Complete Profile.

#### 3.1.6 Forgot Password → Verify Code → Reset Password (`PatientAuth/ForgotPassword.vue`, `VerifyCode.vue`, `ResetPassword.vue`)
**A. Identification**
- All routes sit under `guest:student,employee,web`, so signed-in staff are also bounced from this flow.
- Controllers: `PatientForgotPasswordController`, `PatientPasswordResetVerificationController`, `PatientNewPasswordController`.

**C. Implementation**

| Step | Validation | Behaviour |
|---|---|---|
| Request code | `email required|string|email` | Looks the patient up with `findPatientByEmail` (Student first; returns null if `must_change_password`). If found, `issue()` creates a 6-character code, stored hashed, valid **10 min**, with a **60 s per-patient cooldown**. Delivery failure is swallowed so the response stays generic. Always stores the email in session and redirects to Verify with "If that email is on file…". |
| Verify code | `code required|size:6` | `verify()` atomically claims an attempt (max **5** per code). On success it stores `verified_type`/`number`/`at` in the session. |
| Resend | — | Rate-limited to 1 per 60 s per `email|ip` (RateLimiter), plus the per-patient cooldown. |
| Reset | `password required|min:8|confirmed` | Checks the 15-minute verification window (**broken**, finding 1), hashes the new password, then calls `forget('patient_password_reset.*')` (**broken**, finding 2). |

- Table `patient_password_reset_codes`: `patient_type`, `patient_number`, `code_hash`, `attempts`, `expires_at`, `used_at`. No FK.
- `PatientPasswordResetCodeNotification` sends mail synchronously (`notifyNow`) and ignores `email_opt_out`.

**F. Observations**
- `VerifyCode.vue` receives no `status` prop, so the server's "If that email is on file…" and resend messages are dropped.
- The resend cooldown error is set on `resendForm.errors.code`, but the template only renders `form.errors.code`, so it is probably never shown (NOT VERIFIED).
- The resend success text is set client-side even when no code was sent.
- Neither page has a back-to-login link.
- `ResetPassword` has no show-password toggle.

#### 3.1.7 Account Activation (`Auth/ActivateAccount.vue`)
**A. Identification**
- `GET`/`POST /patient/activate/{type}/{id}` → `ActivateAccountController`.
- Middleware: `guest:student,employee`, `signed`, `throttle:6,1`.
- The link comes from `PatientAccountCreatedNotification::activationUrl`: `temporarySignedRoute`, valid **7 days**.
- Sent by `ActivationInvite::sendNow` (synchronous) or `::queue` (CSV import).

**B. Components**
- `PatientProfileFields`:
  - ID (display only), names, M.I. (maxlength 1), suffix (20), birthdate, email.
  - `StudentRoleFields` (students) or `DepartmentSelect` (employees).
  - Password and confirmation.
  - A "verified" checkbox.

**C. Implementation**
- The form is `usePatientProfileForm(profile).transform(…)`. It posts to `props.activateUrl`, the exact signed URL, so the signature stays valid.
- Validation comes from `PatientProfileSetup::rules()`:

  | Field | Rule |
  |---|---|
  | names | `required|max:255` |
  | `middle_initial` | `max:1` |
  | `suffix` | `max:20` |
  | `birthdate` | `required|date|before:today` |
  | `email` | `required|email|max:255` + cross-roster `email_hash` uniqueness |
  | `password` | `required|min:8|confirmed` |
  | `verified` | `accepted` |
  | student role fields | `StudentRoleFields::rules()` |
  | employee department | `EmployeeDepartmentField::rules()` (active department, or the one already held) |

- `PatientProfileSetup::complete()` writes the profile with a lower-cased email and sets `must_change_password=false`. The patient is then logged in and redirected to `{type}.home`.
- Single use: `resolvePatient` returns null unless `must_change_password` is still true. An invalid or used link redirects to login with a status message, shown in green.

**F. Observations**
- The birthdate input has no `max` attribute.
- The sport and student-assistant-department inputs have placeholders but no `<label>`.
- The "verified" checkbox has no HTML `required`.
- A staff user who is signed in can open the link and end up with a patient guard in the same session (NOT VERIFIED).

#### 3.1.8 Complete Profile (`Auth/CompleteProfile.vue`)
**A. Identification**
- `GET`/`POST /{student|employee}/profile/complete` → `ProfileCompletionController@edit`/`update`.
- Reached via `EnsureProfileIsComplete`, which redirects whenever `must_change_password || birthdate === null` on protected routes.

**C. Implementation**
- Fields: current password plus `PatientProfileFields`.
- The route name is chosen client-side from `page.url.startsWith('/employee')`.
- Backend: `current_password required`, then `Hash::check`, then `PatientProfileSetup::complete`.
- No throttle.
- `edit()` does not check whether completion is still needed, so the page can be re-submitted at any time.

**F. Observations**
- There is no logout or other way out of this page. The GuestLayout "Patient Login" link redirects back to it.

#### 3.1.9 Staff Profile (`Profile/Edit.vue` + Partials)
**A. Identification**
- `GET`/`PATCH`/`DELETE /profile` → `ProfileController`.
- `PUT /password` → `Auth\PasswordController@update`.
- Uses `AuthenticatedLayout`, so the sidebar shows only 3 items.

**B. Components**
- `UpdateProfileInformationForm`: name and email.
- `UpdatePasswordForm`: current, new, confirm.
- `DeleteUserForm`: a `Modal` asking for the password.

**C. Implementation**
- All three use `useForm`.
- **Profile** (`ProfileUpdateRequest`):
  - `name required|max:255`.
  - `email required|lowercase|email|max:255`, unique by `email_hash` excluding the user.
  - Changing the email clears `email_verified_at`.
- **Password**:
  - `current_password required|current_password`.
  - `password required|Password::defaults()|confirmed`.
  - On error the fields are reset and focused.
- **Delete**:
  - `abort_if(clinicStaff !== null, 403)`. Every staff account gets a 403, yet the form is always shown.

**D. Constraints**
- None of these routes are throttled, so `current_password` guesses are unlimited.
- Changing a staff email does not require the current password; the patient side does.

### 3.2 Patient Portal module (shared by students and employees)
Both patient types use the same pages under the `student.`/`employee.` route prefixes. `Concerns\ResolvesPatient` resolves `user('student') ?? user('employee')`. Shared patient props: `patientType`, `studentName`, `studentNumber`, `notificationCount` (unread + legacy), `apeEligible`.

**Privacy note:** the shared prop `auth.user` contains the **full patient model**, including the decrypted email, birthdate, `must_change_password` and `is_active`. Only `password`, `remember_token` and `email_hash` are hidden.

#### 3.2.1 Patient Home (`Patient/Home.vue`)
**A. Identification**
- `GET /{type}/home` → `PatientHomeController@show`.
- Poll endpoint: `GET /{type}/clinic-traffic` → `@trafficStatus` (JSON).
- Layout: `ClinicPortalLayout` (brand "Patient Portal").

**B. Components**
- Greeting and status banner.
- Amber **reschedule-offer card**: Accept, or Decline (Decline asks via a danger `ConfirmDialog`).
- "Your next appointment" hero card: countdown, `StatusBadge`; empty state links to booking.
- "Also scheduled" list.
- `ClinicTrafficList`: per-branch traffic with "Updated …".
- "Notes from your clinic": dispensing notes.
- "Recent updates": 3 items plus a link to all notifications.

**C. Implementation**
- Server props:
  - `upcomingAppointments`: pending or approved, `scheduled_at ≥ now`, limit 5.
  - `rescheduleOffer`: the first `withOutstandingOffer()`.
  - `careNotes`: the latest 10 `DispensingRecord`s.
  - `clinicTraffic`: traffic for active clinics, defaulting to `low`.
  - `recentActivity`.
- **Traffic polling:**
  - `setInterval` every **15000 ms** (`TRAFFIC_STATUS_POLL_MS`) using `fetch`, only while the tab is visible.
  - Refreshes immediately on `visibilitychange`; an `AbortController` cancels stale requests.
  - On error it silently keeps the last data.
- **Offer actions:** `offerForm = useForm({})` PATCHes accept or decline. Buttons are disabled while processing. The policy check is `respondToOffer`.
- The polling endpoint has no throttle.

**F. Observations**
- `countdown()` uses `Math.ceil(ms/day)`, i.e. elapsed time rather than calendar days. An appointment later today shows "Tomorrow".
- Server datetimes have no timezone and are parsed as browser-local.
- `offerForm.errors` are never rendered.
- The decline `ConfirmDialog` gets no `processing` prop.
- Accept has no confirmation step, while Decline does.
- The poll fails silently and has no `aria-live`.
- Care-note items are keyed by `item.name`, so duplicate names collide.

#### 3.2.2 Patient Account (`Patient/Account.vue`)
**A. Identification**
- Routes `/{type}/account*` → `PatientAccountController` (`edit`, `update`, `sendPasswordResetCode`, `resendPasswordResetCode`, `verifyPasswordResetCode`, `updatePassword`, `updatePreferences`).
- Throttles:

  | Routes | Throttle |
  |---|---|
  | update | `throttle:6,1,patient-contact-update` |
  | code / resend | `patient-code-request` |
  | verify | `patient-code-verify` |
  | password, preferences | none |

  Keys are scoped to the authenticated patient.

**B. Components**
- Read-only "Your details" `<dl>`.
- "Contact details": email; the current-password field appears only when the email has changed.
- **Password flow:** a 3-step client state machine `idle → verifying → resetting`:
  1. Send code.
  2. Enter code, with resend/cancel.
  3. New password.
- "Notification preferences": an `email_opt_out` checkbox.

**C. Implementation**
- Four separate `useForm` instances, all with `preserveScroll`, each disabled while processing.
- **Contact** (`UpdatePatientContactRequest`):
  - `email required|lowercase|email|max:255`, with a uniqueness check that is skipped until the password is confirmed.
  - `current_password:{guard}` is required only when the email hash changes.
- **Verify code:** sets `logged_in_verified_at` in the session.
- **Update password:** `min:8|confirmed`, then the session is regenerated (expiry and clearing bugs: findings 1 and 2).
- **Preferences:** `email_opt_out required|boolean`.

**F. Observations**
- After "send code", the UI always moves to the verifying step, even when sending failed or the cooldown applied (the error banner shows in green).
- The step state is client-only and resets on reload.
- The code input has the `inputmode` issue (finding 8).
- The copy says "keep both current", but only email remains (phone/SMS retired).
- The preferences copy omits that password-reset code emails ignore the opt-out.
- The email input lacks `required`.

#### 3.2.3 Book / History / Notifications / APE
- Booking, history and notifications: §3.3.1–3.3.3.
- Patient APE Compliance: §3.5.9.

### 3.3 Appointments and Scheduling module (patient and staff)

**Uncommitted working-tree changes in this module:**

| File | Change |
|---|---|
| `StoreStudentAppointmentRequest.php` | Adds `bail`, a booking-horizon check, `ClinicAvailability::isSlotBookable`, and a pending-General cap. Drops the `full_name`/`id_number` rules. |
| `StudentAppointmentController@store` | Now runs in a transaction with a `lockForUpdate` on the patient row and re-checks the pending-General cap. Adds the `bookingHorizonDays` prop. |
| `ClinicMasterScheduleApiController@indexAvailabilities` | A branch row now wins over a global row; slot keys come from `config('clinic.slots')`. |
| `ClinicAvailability::isSlotBookable()` | New method. Its docblock was inserted above the existing `scopeForBranch` docblock, so two docblocks are stacked at L29-40. |
| `StudentAppointment::pendingGeneralLimitReached()` | New method. |
| `config/clinic.php` | Adds `booking_horizon_days` (56) and `max_pending_general_appointments` (2). |
| `routes/web.php` | Adds `throttle:6,1,appointment-booking` to both store routes. |
| `ClinicMasterSchedule.vue` | Label/id wiring only. |
| `SchedulingScaffold.vue` | Adds `isBeyondHorizon`. |

**Shared rules**

*Statuses:* `pending`, `approved`, `rejected`, `rescheduled`, `cancelled`, `completed`, `missed`. `StudentAppointment::SLOT_RELEASING_STATUSES` = cancelled, rejected, rescheduled.

*Policy* (`app/Policies/StudentAppointmentPolicy.php`):
- `view`, `cancel` and `respondToOffer` check ownership only (`student_number`/`employee_number` match).
- **`manage()` always returns `true`** (verified, L37-40). Staff actions are therefore gated only by route permission, with no branch or type scoping.

**Appointment state machine (where each transition is enforced)**

| Transition | Actor / handler | Guard |
|---|---|---|
| new → `pending` | Patient, `StudentAppointmentController@store` | Booking rules below |
| `pending` → *(row hard-deleted)* | Patient, `@cancel` | Ownership only |
| **any non-pending → `cancelled`** | Patient, `@cancel` (verified L189-193) | Ownership only. **No status check**: a crafted PATCH can cancel `approved`, `completed`, `missed` or `rejected` rows. The UI shows Cancel only for pending. No cancellation time window. |
| `pending` → `approved` | Staff, `ClinicMasterScheduleApiController@approve` | 409 unless pending. Re-approving an already approved row returns 200 without notifying. No past-slot check. |
| `pending` → `rejected` | Staff, `@reject` | 409 unless pending. Remark `nullable|max:1000` on the server; the UI requires it. |
| `pending` → `rejected` (bulk) | `@storeAvailabilityBulk` when a slot is closed | Mass update of pending rows at that date and time. Notified via `NotifySlotClosureCancellationsJob`. |
| `pending` → `rescheduled` (offer) | Staff, `@reschedule` | 409 unless pending. `slotIsOpen` (422 if closed). `slotIsTaken` is checked in a transaction **without a lock**. Sets `proposed_scheduled_at` and `reschedule_offer_expires_at = min(now+3d, proposed)` (`config('clinic.reschedule_offer_days')`, env `CLINIC_RESCHEDULE_OFFER_DAYS`). |
| `rescheduled` → `approved` | Patient, `@acceptReschedule` (on `Patient/Home.vue`) | `hasOutstandingOffer`, `slotIsTaken`, `hasConflictingActiveAppointment`, in a transaction. Unique-violation `QueryException` is caught. |
| `rescheduled` → `cancelled` | Patient, `@declineReschedule` | `hasOutstandingOffer` |
| `rescheduled` → `cancelled` | `ExpireRescheduleOffersJob` (hourly) | No lock against a concurrent accept (race NOT VERIFIED) |
| `approved` → `missed` | `appointments:mark-missed` (every 5 min, `scheduled_at <= now−30min`) | Mass update, no notification |
| **any → `approved` / `completed` / `missed`** | Staff, `@updateStatus` (route `clinic.appointments.status`; holders of master, physician or dentist schedule permission) | **Verified L69-80:** validates only `in:approved,completed,missed`. No from-state, branch or type check, no notification, bypasses `lockForCompletion`. Rejected→approved, cancelled→completed, or a physician changing a dental appointment are all possible. |
| `pending` with a past slot | — | **No automatic transition.** It stays pending forever. |

**Booking rules** (patient `store`)

Server-side checks in `StoreStudentAppointmentRequest` + controller:
- `scheduled_at`: `bail|required|date|after:now`, then a closure that checks, in order:
  1. Horizon: no more than `booking_horizon_days` (56) ahead.
  2. `ClinicAvailability::isSlotBookable`:
     - seconds must be 0;
     - Mon–Fri only;
     - time must be in `config('clinic.slots')` = 09:00, 11:00, 13:00, 15:00;
     - an availability row must exist (branch row takes precedence over the global row), with `is_open` and the slot key present.
  3. `StudentAppointment::slotIsTaken`: counts active bookings plus held offers.
- `appointment_type`: `in:Cleaning,Pasta,General`. The server does **not** check that the branch offers the service; only the UI does.
- `clinic_branch`: must be an active clinic with `accepts_appointments`.
- `reason`: nullable, max 500. **The page has no reason input.**
- Pending-General cap (≥2 pending General appointments blocks a new one): checked in the validator, then re-checked under the patient-row lock.
- Dental once per semester:
  - Cleaning and Pasta share one allowance. Semesters are `YYYY-S1` (Jan–Jun) and `YYYY-S2` (Jul–Dec).
  - A `missed` or `completed` visit still uses up the allowance.
  - This check is not under the lock.
- Holidays: there is no holiday model. Days are closed unless a `clinic_availabilities` row opens them.
- Rate limit: `throttle:6,1,appointment-booking` on store only. Cancel, accept and decline are not throttled.
- Timezone: the client sends wall-clock `Y-m-d H:i:00`; the server parses it in Asia/Manila.

DB constraints:
- Partial unique index `(COALESCE(clinic_branch,''), scheduled_at) WHERE status NOT IN (cancelled, rejected, rescheduled)` (migration `2026_09_19_100000`): one active booking per branch per slot. `missed` and `completed` rows still occupy the slot.
- `proposed_scheduled_at` (offer holds) has **no unique constraint**.
- Unique `(student_number, appointment_type, type_semester)` for active rows (`2026_05_08_060000`):
  - It never applies to employees, whose `student_number` is NULL.
  - General has `type_semester` NULL, so it is unconstrained.
- `clinic_availabilities` has **no unique** on `(date, clinic_branch)`, so its `firstOrNew` is not race-safe.
- FKs: `student_number` and `employee_number` cascade; `clinic_id` and `parent_appointment_id` are nullOnDelete.
- `reason`, `rejection_note` and the clinical fields use the `encrypted` cast.

Booking race: `store()` does **not** catch `QueryException`, unlike `acceptReschedule`. A concurrent duplicate that slips past validation would hit the unique index and return the generic 500 (inferred).

**Jobs and notifications**
- `appointments:send-reminders` (hourly): `SendAppointmentRemindersJob` sends `AppointmentReminderNotification` for approved appointments tomorrow, stamps `reminder_sent_at`, and runs with `WithoutOverlapping`. The reminder copy says "cancel through the portal", but **the portal has no Cancel for approved appointments**.
- `appointments:expire-reschedule-offers` (hourly): sends `RescheduleOfferExpiredNotification`.
- `AppointmentStatusChangedNotification`:
  - Channels: database, plus mail unless `email_opt_out` or there is no email.
  - It implements `ShouldQueue`, but callers use `notifyNow`, so it sends synchronously. Errors are caught and logged in `notifyPatient`.
- The scheduler only runs when the external pinger calls `/internal/run-scheduled-tasks`.

#### 3.3.1 Book Appointment: `StudentAppointments/SchedulingScaffold.vue` ⚠️UNCOMMITTED
**A. Identification**
- Page: `GET /{student|employee}/appointments` → `StudentAppointmentController@index`. Guard `student`/`employee`, plus `profile.complete`.
- Actions: `POST …/appointments` (`@store`) and `PATCH …/{id}/cancel` (`@cancel`).
- JSON: `GET /clinic/availabilities` (`ClinicMasterScheduleApiController@indexAvailabilities`; `auth:web,student,employee`, no permission check).
- One page serves both patient types. `Concerns\ResolvesPatient::resolvePatient` picks the guard; the `patientType` prop prefixes the route names.

**B. UI components**
- `ClinicPortalLayout` + `usePatientNavigation` + `useUnreadIndicator`.
- "My Appointments / Recent": the first 3 non-cancelled rows, each with a `StatusBadge` and a Cancel button (pending only).
- Flash `status` banner.
- Type buttons; satellite-branch buttons are disabled when the branch's `services` lack the type.
- Mon–Fri month calendar with legend, spinner overlay and inline error.
- **Inline (non-`Modal`) time-slot popup.**
- "Appointed Schedule" summary and Submit button.
- `ConfirmDialog` for cancel, toasts, and `InputError` for type, branch and `scheduled_at`.

**C. Implementation**
- Inertia props:
  - `appointments`.
  - `allBookedTimes`: `occupiedTimesBetween`, from this month to month+2, per active branch.
  - `bookingHorizonDays`, `clinicBranches` (name, services), `status`.
- Availability loading: `useClinicApi().loadAvailabilities` via `fetch`, with an `AbortController` and a request token.
- Polling:
  - `AVAILABILITY_POLL_MS = 15_000` while the tab is visible, plus `visibilitychange`/focus refreshes (400 ms debounce).
  - **`allBookedTimes` is never refreshed**, and the API's per-slot `booked` count is ignored.
- Form:
  - `useForm({full_name, id_number, scheduled_at, appointment_type, clinic_branch, reason})`. `full_name` and `id_number` are ignored by the server.
  - Submit is `:disabled="form.processing || !canSubmit"`.
  - Cancel **reuses the booking form** (`form.patch`), then calls `router.reload()`.
- Dates are local `Date` math (`isPastDay`, `isBeyondHorizon`) in the **browser** timezone; the server uses Asia/Manila.

**D. Frontend restrictions**
- The branch must offer the type.
- Mon–Fri only, not in the past, within the horizon.
- At least one API-open slot not in `allBookedTimes`.

**F. Observations**
- Closing the time popup keeps `selectedDate` and the previous `selectedTime` (initially `'11:00'`), even if that slot is closed. Submit stays enabled and the server rejects it.
- The cancel copy says "the student is notified", but no notification is sent and the user may be an employee.
- "Recent" shows the **earliest** 3 rows, which can include past or rejected ones.
- A pending cancel hard-deletes the row, so it vanishes from History.
- The popup has no `role="dialog"`, no Escape handling and no focus trap. Month nav buttons are `<`/`>` text with no aria-label.
- Slot times are hard-coded in 4 places (`SchedulingScaffold.timeSlots`, `WeeklyCalendarGrid.slotKeys`, `ClinicMasterSchedule.toggleSlot`, `useProviderSchedule.SLOT_TIMES`), duplicating `config('clinic.slots')`.
- A successful booking shows both a toast and the flash banner.
- Month navigation is not limited to the horizon.

#### 3.3.2 Appointment History: `StudentAppointments/History.vue`
**A. Identification**
- `GET /{type}/appointments/history` → `StudentAppointmentController@apiHistory`. Despite the name, it renders the Inertia page.

**B. UI components**
- Status filter: `SelectInput` on mobile, pill buttons on `sm+`.
- Card list with `StatusBadge`, Cancel (pending only), and a "Clinic remark" box for rejected/rescheduled rows.
- `EmptyState`-style text and `ConfirmDialog`.

**C. Implementation**
- Data: `orderByRaw('COALESCE(scheduled_at, appointment_date) DESC')->limit(100)`, mapped by `ResolvesPatient::appointmentPayload`.
- **No pagination** (silent 100-row cap).
- **Client-side** status filter (`filteredAppointments`).
- Cancel: `useForm({}).patch`, then `router.reload()`. The server redirects to `*.appointments.index`, so **cancelling from History lands the user on the Book page**.

**F. Observations**
- `statusLabels` lacks `missed`, so the raw lowercase value is shown.
- `parseAppointmentDate(null)` would throw if both date columns are null; whether such rows exist is NOT VERIFIED.
- The confirm dialog does not use `processing`.
- Reschedule offers can't be acted on here; that only happens on Home.

#### 3.3.3 Notifications: `StudentAppointments/Notifications.vue`
**A. Identification**
- `GET /{type}/appointments/notifications` (`@notifications`).
- `PATCH /{type}/appointments/{notification}/read-notification` (`@markNotificationRead`); redirects to `appointments.history?appointment={id}` (page, expansion and highlight are resolved there), or back to the inbox with `?stay=1`.

**C. Implementation**
- Data:
  - `ResolvesPatient::databaseNotifications` (latest 100), merged with `legacyNotifications`, sorted by `updated_at` desc and limited to 100.
  - Legacy rows are appointments with a `rejection_note` and `updated_at < '2026-09-13'`; their ids are `legacy-<id>`.
- Mark as read / click: `useForm({}).patch` calls `markAsRead()` on `$patient->notifications()->whereKey()->firstOrFail()`, so ownership is enforced by the relation scope. For legacy ids it does nothing.
- No polling; relative times are computed client-side.

**F. Observations**
- The count chip counts unread plus legacy items but is labelled as a total.
- Legacy items never age out, can't be dismissed, and count toward the badge permanently.
- Reminder notifications have no `status`, so they render as "info".
- A ConfirmDialog guards a non-destructive mark-as-read. There is no "mark all read".

#### 3.3.4 Clinic Master Schedule: `ClinicStaff/ClinicMasterSchedule.vue` ⚠️UNCOMMITTED (label/id only)
**A. Identification**
- Page: `GET /clinic-master-schedule` → `ClinicStaffClinicMasterScheduleController` (invokable). Permission `clinic_master_schedule` (Super Admin, Director, Nurse).
- Branch context:
  - Staff with `clinic_master_schedule_branch_filter` may switch branch via `?branch=`.
  - Everyone else is locked to their `clinic_branch` (null = all branches).
  - Implemented in `ClinicMasterScheduleApiController::resolveBranchContext`.

**B. UI components**
- Key figures: five `MetricCard`s (pending, upcoming, rejected, approved) plus `ClinicTrafficStatusCard`.
- `ClinicTrafficStatusCard`: status dropdown and a view-other-branch control.
- `WeeklyCalendarGrid`:
  - Mon–Fri × 4 slots.
  - "Manage Availability" mode with Save/Cancel.
  - Branch buttons; Prev / This Week / Next.
- `RequestsPanel`: Pending / Rejected toggle in one card. Pending rows have Approve, Reschedule (disabled when no slot is offerable) and Reject; Rejected rows show the staff remark and who rejected it.
- Three `ConfirmDialog`s:
  - reject (required reason textarea);
  - reschedule (slot `<select>` + remark);
  - close slots (remark + affected count).
- `LayoutTeleport` for the page title; toasts.

**C. Implementation**
- Initial props:
  - `summary`, `pendingRequests`, `rejectedRequests` (from `App\Support\ClinicScheduleSnapshot::build`).
  - `currentStaff`, `clinicBranch`, `canToggleBranch`, `availableBranches`.
  - `trafficStatus` (`ClinicTrafficStatusSnapshot::build`).
- Polling:

  | Data | Endpoint | Interval / trigger |
  |---|---|---|
  | Schedule snapshot | `/clinic/schedule/snapshot` | `SCHEDULE_SNAPSHOT_POLL_MS = 20000`, plus visibility/focus (300 ms debounce) |
  | Traffic status | `/clinic/traffic-status` | `TRAFFIC_STATUS_POLL_MS = 15000`, with abort and an `isAtLeastAsRecent` guard |
  | Availabilities | — | **Not polled.** Loaded on mount, week change, branch change and after actions. |
- Branch switch: `router.get(route('clinic.master.schedule'), {branch}, {preserveState, replace})`.
- Snapshot contents:
  - pending: all pending, ordered by `created_at` (FCFS);
  - rejected: today's;
  - upcoming: the next 7 days, excluding cancelled only;
  - approved: all, with no date window.
- Approve, reject and reschedule go through `fetch` in `useClinicApi`, followed by a snapshot refresh.
- Manage mode stages `selectedSlots[date][time]` and sends everything in one `POST /clinic/availabilities/bulk`. The affected-pending count is computed client-side.
- Validation:

  | Action | Frontend | Backend |
  |---|---|---|
  | Reject | reason required (`trim`) | `remark nullable|max:1000` |
  | Reschedule | slot + remark required | `proposed_scheduled_at required|date|after:now` |
  | Bulk save | — | `updates.*.date required|date`, `is_open boolean`, `slots.* string|max:5` (not checked against configured slots), `remark max:1000`. 422 if an `is_open` row has a null branch. |
  | Single `storeAvailability` | — | Raw `slots` accepted without validation |
- Duplicate-submit protection:
  - The three dialogs use `processing`; grid Save uses `isSaving`.
  - **Approve has no guard**: the sidebar's `approvingId` prop is never passed. The idempotent backend makes this harmless.
- Offerable slots are taken from the loaded window: open, `booked === 0`, and after the browser's current time.

**D. Constraints**
- Bulk closure rejects only **pending** rows. Approved rows and held offers in a closed slot are left untouched.
- The closure diff runs against the branch's own row only. If the day was opened by a global row, nothing is rejected.
- **Authorization gap:** `manage()` is always true, and approve, reject, reschedule and `destroyAvailability` do not check branch ownership. A branch-locked nurse can act on another branch's records by id.
- `destroyAvailability` has no UI caller.
- Traffic status: `ClinicTrafficStatusController@update` writes only the staff member's own non-global clinic (`abort_unless`), via an atomic `upsert` on `clinic_id`. `clinic_traffic_statuses.clinic_id` is unique, with a Postgres CHECK on status.
- Staff-side `slotIsOpen()` differs from the patient-side `isSlotBookable`:
  - no weekend, config-slot or horizon checks;
  - **no branch-over-global precedence**;
  - returns true if the table is missing.

**F. Observations**
- Dead code in `useClinicApi`: `updateSlotAvailability` (unreachable; its `window.confirm` copy is wrong), `toggleAvailability` (uses a UTC `toISOString` date key), `saveSlots`, `saveAvailabilityForDate`.
- `rescheduledRequestsLive` is fetched but never rendered.
- No "All branches" button: once a global user picks a branch, the URL is the only way back.
- Grid cells are clickable `div`s with no keyboard access; the × button is hover-only.
- In the null-branch view, availabilities from different branches collapse per date with arbitrary precedence.
- The ConfirmDialog `error` prop is unused; errors go to toasts.
- Copy says "student" where the patient may be an employee.

#### 3.3.5 Physician / Dentist Schedule: `ClinicStaff/ProviderSchedule.vue` (shared page)
**A. Identification**
- Routes:
  - `GET /physician/schedule` and `/physician/schedule/appointments` (`permission:physician_schedule`, `->defaults('specialty','physician')`).
  - The `dentist.*` twins (`dentist_schedule`).
- Handler: `ProviderScheduleController@index` (page) and `@appointments` (JSON). `validateSpecialty` returns 404 for anything else.
- Types: physician = `['General']`; dentist = `['Cleaning','Pasta']`.
- Branch = the staff member's own `clinic_branch` (null = all).
- One Vue page serves both specialties.

**B. UI components**
- Header stat chips: This Month, Today, Pending.
- `MonthCalendar`: 42-day grid with loading overlay and dot indicators.
- Day Schedule panel with 4 slot cards:
  - Approved cards are clickable (`role=button`, Enter) and open Odontogram or Clinical Triage via `router.visit`.
  - Per-card status `<select>` (Approved/Done/Missed) with a `ConfirmDialog`.
- "Slots booked" bar.

**C. Implementation**
- `composables/useProviderSchedule.ts` fetches `?start&end` for the visible grid.
  - Polls every `POLL_MS = 30_000` and on `visibilitychange`, with an `AbortController`.
- `@appointments`:
  - Validates `start`/`end` `required|date`, `after_or_equal`; no maximum range.
  - Returns approved, completed and missed rows for the specialty's types and the staff member's branch.
- Summary chips are static props and are not refreshed by the poll.
- Status change: `fetch` PATCH to `clinic.appointments.status`; `statusSaving` drives the dialog's `processing`. On success the local status is mutated.

**D. Constraints**
- Backend `updateStatus` has no from-state, branch or type check (see the state machine).
- Setting a past appointment back to `approved` gets flipped to `missed` by `mark-missed` within 5 minutes.

**F. Observations**
- Header shows "Viewing: {clinicBranch} Clinic", which renders as "CS Clinic Clinic".
- Status-change failures are silently swallowed (`catch {}`).
- The `<select>` uses one-way `:value`; cancelling the confirm may leave the select showing the new value (NOT VERIFIED).
- `appointmentAtSlot` uses `.find`, so global staff see only one appointment per slot even when there is one per branch.
- `goToConsultation` passes `student_number` only; the JSON omits `employee_number`, so employee appointments navigate with a null id.
- Every poll sets `isLoading`, which dims the calendar and blocks clicks (`pointer-events-none`) every 30 s.
- `MonthCalendar` prev/next buttons have no aria-label.
- `Components/AppointmentDetailModal.vue` is **not imported anywhere** (dead component).

### 3.4 Clinical module

**Uncommitted changes:** `ConsultationForm.vue`, `DispenseMedicineForm.vue`, `SymptomSelector.vue`, `AddSymptomModal.vue` and `PatientRegistration.vue` have accessibility-only edits (`useId()` `for`/`id` pairs, `<fieldset>/<legend>`, BP `aria-label`s, a new `inputId` prop on SymptomSelector). No logic changes.

**Shared facts**
- Authorization is **route middleware only**.
  - `DentalRecordPolicy`, `DispensingRecordPolicy` and `PatientMedicalInfoPolicy` all have `manage()` returning `true`, and **no clinical controller calls them**.
  - `Concerns\ResolvesPatient` is used only by patient-portal controllers.
- `ClinicScope` is applied to `InventoryItem` and `DispensingRecord`, not to `DentalRecord`.

#### 3.4.1 Clinical Triage: `ClinicStaff/ClinicalTriage.vue`
**A. Identification**
- Route: `GET /clinical/triage` → `ClinicalTriageController@index`.
  - Props: `bodyRegions` (`BodyRegion` ordered by `sort_order`).
  - Permission: `clinical_triage` OR `consultation_dispensing`.
- Endpoints it calls (all JSON, see §2.2):

  | Endpoint | Used for |
  |---|---|
  | `clinical.patient.suggest` | Typeahead suggestions |
  | `clinical.patient.search` | Exact patient lookup |
  | `clinical.patient.history` | Patient history |
  | `clinical.consultation.store` | Save consultation |
  | `clinical.symptoms.index` / `clinical.symptoms.store` | Symptom catalog search / add |
  | `clinical.inventory.search` | Item search for dispensing |
  | `clinical.dispense` | Stand-alone dispense |
  | `clinical.patients.quick` | Quick register |
- Shared by nurse-type and physician-type roles. The search, suggest and history endpoints are also used by Odontogram.
- **What the page shows by permission** (reads `auth.permissions`, L96-106):

  | Flag | Rule | Effect |
  |---|---|---|
  | `canConsult` | has `consultation_dispensing` | "New Consultation" + `ConsultationForm` |
  | `canDispense` | has `dispensing` or `consultation_dispensing` | "Dispense Medicine" + `DispenseMedicineForm` |
  | neither | — | Placeholder: "requires physician access" |
  | default tab | — | `consultation` if `canConsult`, otherwise `dispense` |

  - With default roles, Nurse gets the **dispense UI**. The code comments at L92-95 and L501-502 claim nurses get no data-entry forms; that is no longer true.
  - A user holding only `dispensing` cannot load the page, but can still call the dispense endpoints.

**B. Components**
- Title via `LayoutTeleport`; "Success!" banner.
- `Clinical/PatientSearchBar`:
  - ARIA combobox: `role=combobox`, `aria-activedescendant`, `listbox`/`option`.
  - Keys: ↑/↓ wrap around, Enter selects, Esc closes. Selection uses `@mousedown`, with a 150 ms blur delay.
  - "Clear" button; "Fetching…" while loading.
- Amber quick-register panel, shown whenever `searchError` is set. Fields: First name, Last name, M.I.
- `PatientProfileCard`:
  - Shows avatar initial, name, ID, age badge, program, role, college, Total Visits.
  - When empty: a dashed "No patient selected" state.
- Left column:
  - Actions card.
  - `PatientHistoryCard` with an All/Dental/General filter, built from `HistoryGroupCard` → `PastRecordCard` with nested follow-ups, scrollable to `max-h-96`.
- Right column, sticky with internal scroll:
  - With no patient: a disabled `<fieldset>` preview of the form.
  - Otherwise one of `ConsultationForm`, `HistoryDetailPanel` or `DispenseMedicineForm`.
- `ConsultationForm`:
  - Vitals: BP systolic 0–300 / diastolic 0–200; temperature step 0.1 with no range. All marked "(Optional)".
  - Repeatable body-region blocks, each a region select + `SymptomSelector`.
  - Nurse Remarks (optional).
  - Optional "Medicines / Supplies Dispensed" section with an inventory search, −/+ steppers and notes.
  - Sticky footer.
  - A `ConfirmDialog` stating the record "cannot be edited afterward", with a summary.
- `DispenseMedicineForm`:
  - Inventory search with stock colouring: >10 green, 1–10 amber, 0 red.
  - Selected-items table with steppers, a notes field, and a `ConfirmDialog` ("cannot be undone").
- `SymptomSelector`:
  - Input is disabled until a region is chosen.
  - Results show a "(Systemic)" tag.
  - "No symptoms found" offers "+ Add symptom", which opens `AddSymptomModal` (`Modal` max-w md, with `FilterMultiSelect` for regions and a Systemic checkbox).
  - Invalid chips are shown in red.
- `HistoryDetailPanel` shows vitals, symptoms by region, notes and medicines. Dental records render as `DentalHistoryDetail` with a read-only `OdontogramChart`.

**C. Implementation**
- **Patient typeahead** (`composables/usePatientSuggestions.ts::suggestPatients`):
  - Native `fetch` GET `clinical.patient.suggest?q`, with `Accept: application/json`.
  - **300 ms debounce** (`setTimeout`); each new request aborts the previous one (`AbortController`).
  - No client-side minimum length. The server returns `[]` when `mb_strlen(trim(q)) < 2`.
- **Suggest backend** (`ClinicalTriageController@suggestPatients` L140-196):
  - Validation: `q nullable|string|max:100`.
  - Pattern `'%'.strtolower(q).'%'`, matched against `CAST(number AS TEXT/CHAR) LIKE`, `LOWER(first_name) LIKE`, `LOWER(last_name) LIKE`.
  - Case-insensitive and partial, but **first and last names are matched separately**, so a full name like "Juan Dela Cruz" does not match.
  - **LIKE wildcards are not escaped**, unlike Patient Management and APE.
  - Students and employees are each fetched (limit 10, ordered by `last_name`), concatenated, then cut with `take(10)`. **Students come first and can crowd out every employee.**
- **Exact lookup** (`useClinicalTriage.ts::fetchPatientRecord` → `@searchPatient` L57-103):
  - Triggered by Enter with nothing highlighted, by picking a suggestion, or by `?student_number=` on mount.
  - A non-digit query returns 404, so **typing a name and pressing Enter always shows "not found"** and opens the quick-register panel.
  - Lookup order: `PatientMedicalInfo` by student/employee number, then `Student::find`, then `Employee::find`.
  - Payload: `total_visits` counts appointments of **every** status; `active_cases` is hard-coded to 0; `email` and `avatar_url` are always null.
  - **Any** non-OK response (403 and 500 included) sets `searchError` and shows the quick-register panel.
- **History** (`usePatientHistory.ts` → `@getMedicalHistory` L202-273):
  - Not branch-scoped (deliberate, per its docblock).
  - Takes the top-level appointments (all statuses, eager-loaded with dispensing and follow-ups, limit 10) plus the latest 10 dental records (given negative ids), merges them and keeps 10.
  - **Verified:** `mapAppointment` sets `doctor_name` to the **currently logged-in viewer's name** (`$staffName = auth()->user()?->name`, L215/L287), not the recording clinician. Dental records correctly use `submitted_by`.
  - `status` is hard-coded to `'resolved'`.
  - Stand-alone dispenses (`DispensingRecord.appointment_id = null`) **never appear** in history.
- **Consultation submit:**
  - A plain reactive object sent with `fetch` POST, not `useForm`.
  - BP is sent as `"sys/dia"` only when both values are set.
  - `appointment_id` comes from `?appointment_id=` and is **never cleared** for the rest of the page session:
    - Later submits for the same patient hit the "already completed" 200 path and discard the new data silently.
    - Submits for a different patient get a 422 mismatch (inferred).
  - Frontend gates: the submit button is disabled only by `isSubmitting || hasAnyInvalidSymptoms`. `canSubmitForm` (which would require a symptom and remarks) is **dead code**, so **an empty consultation can be submitted**; the backend stores `chief_complaint = 'Follow-up Visit'`.
- **Consultation validation** (`@storeConsultation` L385-404):

  | Field | Rule |
  |---|---|
  | `student_id` | required; closure checks it exists as a student or employee number |
  | `appointment_id` / `parent_appointment_id` | `nullable|integer|exists` |
  | `vitals.blood_pressure` | `nullable|string` (no format check) |
  | `vitals.temperature` | `nullable|numeric` (no range) |
  | `symptom_assessments.*.body_region` | `required_with` |
  | `symptom_assessments.*.symptoms` | `required_with|array|min:1` |
  | `symptom_assessments.*.symptoms.*` | `exists:symptoms,id` |
  | `nurse_remarks` | `nullable|string`, **no max** |
  | `dispensed_items.*.id` | `exists:inventory_items` |
  | `dispensed_items.*.quantity` | `integer|min:1` |
  | `dispensed_notes` | `max:500` |

  - `resolveSymptomAssessments` (L537-578) then looks the region up **by name**, rejects inactive symptoms and symptoms that don't apply to the region (`Symptom::isApplicableToBodyRegion`), and **stores symptom names**, not ids.
- **Duplicate-submit protection:**
  - Button disabled while submitting; `ConfirmDialog` shows `processing`.
  - With an `appointment_id`, `StudentAppointment::lockForCompletion` (`lockForUpdate`) requires: owner matches, branch matches, type `General`, and status approved or completed. A repeat submit returns 200 "already completed" and saves nothing.
  - **Walk-ins have no idempotency protection.**
- **Inventory search** (`useClinicalTriage::searchInventory` → `@searchInventory` L300-314):
  - 300 ms debounce with abort.
  - Server: `LOWER(name) LIKE`, name only; branch plus shared items; limit 10.
  - **No keyboard navigation** in the result list.
  - **Zero-stock items can be selected** (quantity clamps to 1), and the server then rejects them.
- **Stand-alone dispense** (`@dispense` L316-381):
  - Rules: `items required|array|min:1`, `items.*.quantity integer|min:1`, `notes max:500`.
  - Explicit branch check: "This item belongs to a different clinic branch."
  - **Verified bug:** `submitDispenseOnly` sets `dispenseSuccess = true` (L463), then immediately calls `resetDispenseForm()`, which sets it back to false (L479). **The success message never appears.**
- **Quick register** (`POST clinical.patients.quick`, `QuickRegisterPatientRequest`):
  - Extends the full registration request but makes email and birthdate nullable.
  - Routes the number by length (10 → employee) and then validates the 9- or 10-digit regex.
  - The triage panel sends only the typed query plus the names, so `activation_email` is effectively always `no-email`.
  - The route requires `register_patient`, but **the panel is shown to anyone on the page**. A physician (who lacks it by default) gets a 403.
- **Symptom catalog** (`useSymptomCatalog.ts`):
  - 250 ms debounce with abort; fires on changes to `[regionId, query]`.
  - Server `SymptomCatalogService::search`: active symptoms only, `LOWER(name) LIKE`, systemic symptoms OR those linked to the region, limit 50.
  - Creating a symptom (`SymptomController@store` → `SymptomCatalogService::create`):
    - Rules: `name required|max:255`.
    - Must be systemic or have at least one region.
    - A unique `normalized_name` collision becomes "A symptom with this name already exists."
    - The new symptom is auto-selected.
- **Stock and records** (`DB::transaction`):
  - Stock is drawn with `InventoryStockService::distribute` (FEFO, row locks); the batch breakdown it returns is discarded.
  - **No `InventoryTransaction` row is written for dispensing.** A `DispensingRecord` is written instead, with `dispensed_items` cast `encrypted:array` and `notes` encrypted.
  - `DispensingRecord` is created **without `clinic_id`** (it has no saving hook). Under ClinicScope's `OR clinic_id IS NULL`, new records may be visible to every branch (inferred).
  - Walk-ins are created with `source = walk_in`, `status = completed`, `appointment_date = now()`.
- Validating non-numeric patient numbers against Postgres integer keys could produce a cast error, which would surface as a 500 (NOT VERIFIED).

**F. Observations**
- Choosing "Back" in `HistoryDetailPanel` sets the tab to `consultation`. For users without `canConsult`, the right column then renders empty.
- `PastRecordCard` is a clickable `<div>` with no role, tabindex or key handler.
- The symptom chip "×" has no aria-label.
- The search label says "Student / Employee Number", but the placeholder invites a name search.
- No `maxlength` on remarks or notes; the 500-character limit is enforced server-side only.

#### 3.4.2 Odontogram: `ClinicStaff/Odontogram.vue`
**A. Identification**
- Routes:
  - `GET /clinic-staff/odontogram` → `OdontogramController@index` (no props).
  - `POST /odontogram/record` → `@store`.
  - Both require `permission:odontogram`.
  - Reuses the search, suggest and history endpoints.
- Default access: Dentist, Super Admin, Director.
- `canViewHistory` is always true because the route already requires `odontogram`. Its code comment says otherwise.

**B. Components**
- Same `PatientSearchBar` as Triage, but a failed search only shows red text; **there is no quick register**.
- `PatientProfileCard`.
- Category buttons (Cleaning/Pasta), "Reset Chart", and a surface legend.
- `Clinical/OdontogramChart`:
  - 32 teeth, FDI numbering, an SVG tooth plus a 5-polygon surface selector each.
  - Horizontally scrollable, min-width 1200 px.
  - Locked (`inert`) when no patient is selected.
- Save footer ("Last saved …") and a `ConfirmDialog` showing the marked-surface count.
- Collapsible history `<aside>`: `PatientHistoryCard` defaulting to dental, with `aria-expanded`.
- `PatientHistoryRecordModal` showing `DentalHistoryDetail` or `HistoryDetailPanel`.

**C. Implementation**
- **Chart state** (`composables/useOdontogram.ts`):
  - A reactive map of tooth → `{top,left,right,front,back}`, each value `Cleaning` / `Pasta` / null.
  - Every surface **defaults to `Cleaning`**.
  - Switching category resets the whole chart (Cleaning → all marked; Pasta → all null). One chart therefore cannot mix Cleaning and Pasta, contrary to the code comment at L59-65.
  - Clicking a surface toggles it.
  - Only **one tooth may carry Pasta** per chart; the warning text mentions "per semester".
- **Visual bug:** `OdontogramChart.vue::selectorSurfaceClass` returns `fill-emerald-200` for every surface in Cleaning mode. Surfaces toggled off look unchanged but are left out of the save.
- Surfaces respond to mouse `@click` only (no tabindex or keyboard).
- **Save:**
  - `fetch` POST of `{student_number, chart: only marked surfaces, appointment_id?}`.
  - Client-side, at least one surface is required.
  - The chart is not reset after saving, and repeat saves create additional `DentalRecord`s.
  - History is **not re-fetched** after a save.
  - A stale `appointment_id` persists, the same pattern as Triage.
- **Backend** (`OdontogramController@store`):
  - **`chart` is validated only as `required|array`.** Tooth numbers, surface keys, values and the one-Pasta-tooth rule are frontend-only.
  - If `appointment_id` is given: `lockForCompletion(['Cleaning','Pasta'])`, then the appointment is marked completed.
  - Always creates a `DentalRecord` with `chart` cast `encrypted:array`, `submitted_by` = user name, and `clinic_branch`, but **no `clinic_id`**.
- **DB:**
  - `dental_records` has nullable `student_number` and `employee_number` FKs (cascade).
  - Migration `2026_10_03_000000` drops the old `unique(student_number)` **only on pgsql and sqlite**. On MySQL a second chart for the same student would fail (driver-dependent).
  - Whether a per-semester dental rule applies to this flow is NOT VERIFIED.

#### 3.4.3 Patient Registration: `ClinicStaff/PatientRegistration.vue` ⚠️UNCOMMITTED
**A. Identification**
- All routes require `permission:register_patient` (Super Admin, Director, Nurse).
- `GET /clinical/patients/register` → `PatientRegistrationController@create`.
  - Props: `prefillStudentNumber` (from `?student_number`), `registeredPatient` (flash), `importResult` (flash), `colleges` and `departments` (active only).
- Actions:
  - `POST /clinical/patients` → `@store`.
  - `POST /clinical/patients/import/{students|employees}`.
  - `GET …/template` → `CsvTemplateController@{students|employees}`.
- The page does not vary by permission.

**B. Components**
- Success banner: name, ID and activation-email status (sent / no-email / failed).
- Error summary listing **all** `form.errors`, so errors on hidden fields still show.
- Patient Type radios.
- Number field:
  - Student: 9 digits, `pattern=\d{9}`, `maxlength=9`.
  - Employee: 10 digits.
  - Watchers strip non-digits as the user types.
- First and last name, M.I. (maxlength 1), Suffix (20), Birthdate, Email.
- Student-only fields: `CollegeSelect`, Program, `StudentRoleFields` (athlete + sport, student assistant + department). There is **no student "department" input**, though the backend accepts one.
- Employee-only field: `DepartmentSelect`.
- `CsvImportModal` (`Modal` 2xl) holding two `CsvImportPanel`s, one for students and one for employees.

**C. Implementation**
- **Single registration:**
  - `useForm` → `form.post(route('clinical.patients.store'))`, then `form.reset()` on success.
  - Duplicate-submit guard: `:disabled="form.processing"`.
- **Backend rules** (`StorePatientRegistrationRequest`):

  | Field | Rule |
  |---|---|
  | `patient_type` | `in:student,employee` |
  | `student_number` | `required_if` student, `regex:/^[1-9]\d{8}$/`, `unique:students` |
  | `employee_number` | `required_if` employee, `regex:/^[1-9]\d{9}$/`, `unique:employees` |
  | names | `required|max:255` |
  | `middle_initial` | `max:1` |
  | `suffix` | `max:20` |
  | `birthdate` | `required|date|before:today` |
  | `email` | `required|email|max:255`; closure rejects it if `EmailHash::hash` already exists among students or employees |
  | `college_id` | `CollegeField::rules()`: must be an active college |
  | `department_id` | `EmployeeDepartmentField::rules()` |
  | role flags | `StudentRoleFields::rules()`: boolean; `sport` / `student_assistant_department` are `required_if` their flag is set |

  `authorize()` returns true.
- **Persistence** (`DB::transaction`):
  - Creates `Student` or `Employee` with a random unusable password, `must_change_password = true` and `is_enrolled = true`, plus a `PatientMedicalInfo` row.
  - **After** the commit, `ActivationInvite::sendNow` sends the invite synchronously and returns sent / no-email / failed.
- **CSV import** (`CsvImportPanel`):
  - `useForm({file})` with `forceFormData`; `accept=".csv,text/csv"`.
  - `ImportCsvFileRequest`: `mimes:csv,txt|max:5120`.
  - `CsvImportService::import` normalises cells: BOM, Windows-1252 → UTF-8, smart quotes, whitespace.
  - Every row is validated individually:
    - **Student rows:** `email` is required, `birthdate` is optional, and `college` must match an active college name (case-insensitive).
    - **Employee rows:** `department` must match an active department name.
  - Rows are skipped when the number or email hash already exists in the DB or earlier in the file.
  - Each row gets its own transaction, followed by `ActivationInvite::queue`. There is **no file-level transaction**.
  - A row with more cells than the header makes `array_combine` throw a ValueError → 500 (inferred).
  - The result `{created, skipped, errors[{row, errors}]}` is flashed.
- **The same `importResult` prop is passed to both panels**, so one import's result shows under both Students and Employees.
- Whether the import modal stays open after the `back()` redirect is NOT VERIFIED.
- **Templates:** `CsvTemplateController::csv` uses `streamDownload` and writes a header plus one example row. The employee example uses a curly apostrophe ("Registrar’s Office"). Whether the example college and department exist is NOT VERIFIED.

**D. Required fields differ across the three registration paths**

| Field | Full form | Quick register (Triage) | CSV |
|---|---|---|---|
| email | required | optional | required |
| birthdate | required | optional | optional |

DB constraints:
- `students.student_number` and `employees.employee_number` are integer primary keys.
- `email_hash` is varchar(64) and **not unique** on `students`/`employees`; only `users.email_hash` is unique (migration `2026_10_15_000000`). Concurrent duplicate registrations are therefore possible.

### 3.5 Management, Administration and APE Compliance module

**Uncommitted changes in this module:**
- `OutbreakSymptomEligibilitySection.vue`: label/id wiring only.
- `ApeDetailModal.vue`: `useId()` remarks label.
- `ConfirmDialog.vue`: `useId()` note label.

None of these change logic.

#### 3.5.1 Staff Management: `StaffManagement/Index.vue`, `Create.vue`, `ManageStaffModal.vue`
**A. Identification**
- Routes: `/staff` (`staff.management.*`), behind `permission:staff_management` (default: Super Admin, Director).
- Controller: `StaffManagementController@index|create|store|update|updatePermissions|resetPassword`.

**B. UI**
- **Index table:** Name, Email, Employee ID, Role, Assigned Branch (null shows "All Branches (Global)"), Active pill button, and a "Manage" button.
  - The Active pill opens a `ConfirmDialog` (danger tone with a power icon, or success tone).
  - Feedback via toasts.
- **Create page:** name, email, employee_id, role.
  - There is **no branch field**, so new staff are always Global.
  - The page notes that the account can't sign in until a password is set via Reset password.
- **`ManageStaffModal`** (`Modal` 2xl, scrolls at 85vh):
  - Role and branch selects.
  - One row per permission key (19 rows, ungrouped). Each row has a select with "Use role default / Grant / Revoke" and shows the role default.
  - A reset-password sub-form with its own `ConfirmDialog`, shown only when `canResetPassword` is true.

**C. Implementation**
- **Loading:** no search, filter, sort or pagination. `index()` loads every non-trashed staff member with `->get()`, ordered by `employee_id`.
- **Active toggle:** `router.patch(update, {is_active}, {preserveScroll, only:['staff']})`. `togglingId` drives the dialog's `processing` state.
- **Create:**
  - Rules: `name required|max:255`, `email required|email|max:255` (unique by `User.email_hash`, checked in a closure), `employee_id required|max:255|unique:clinic_staff`, `role in:Role::ALL`.
  - The password is set to `Hash::make(Str::random(40))`.
- **Save in the modal:** `form.transform().patch(permissions.update)`.
  - Rules: `role sometimes|in`, `clinic_branch sometimes|nullable|in:<active clinic names>`, `overrides required|array`, `overrides.* in:grant,revoke,default`.
  - Unknown keys are skipped.
  - `default` deletes the override row; anything else calls `updateOrCreate`.
- **Password reset:** `password required|Password::defaults()|confirmed` (framework default, min 8; inferred because no override was found).
- **Modal state:** rebuilt from props on open. Cancel just closes; there is no unsaved-changes prompt.

**D. Authorization rules** (`StaffManagementController`, backend only)
- **No self-change:** a request that would actually change your own role, active state, overrides or branch returns 403.
- **Non–Super-Admin actors:**
  - Cannot touch a super_admin.
  - On a Director they may change the branch only.
  - Cannot grant or revoke `staff_management` (`SENSITIVE_PERMISSIONS`), and cannot make any change that alters the target's sensitive access.
- **Store:** a Director can create only nurse, physician or dentist accounts.
- **Password reset (`canResetPasswordOf`):**
  - Super Admin can reset anyone.
  - Director can reset anyone except super_admin and director.
  - This check is **role-based**, so permission overrides don't apply. It is re-checked under a row lock.
- **Last-admin protection:** `ensureAnotherActiveSuperAdminRemains()` returns a 422 on `role` if the change would leave no active super_admin who still resolves `staff_management`.
- **Concurrency:** `lockForChange()` locks the active super_admin rows in id order, then the target row, inside a transaction.
- **Deactivation:**
  - `deleteSessionsOf()` removes the user's `sessions` rows, but only when the session driver is `database`.
  - `EnsureStaffIsActive` covers all other drivers.
  - Login refuses inactive staff (`LoginRequest` L59).
- **Database:**
  - `clinic_staff`: `user_id` is a unique FK with cascade; `employee_id` is nullable and unique; soft deletes.
  - `clinic_staff_permissions`: unique `(clinic_staff_id, permission_key)`.
  - The `ClinicStaff::saving` hook derives `clinic_id`.

**F. Observations**
- The UI does not disable controls by role. A Director sees editable Super Admin and Director rows, and the server answers with a 403. Inertia `onError` does not fire for a 403, so no toast appears (NOT VERIFIED in a browser).
- There is no delete or archive for staff, even though the model uses soft deletes.

#### 3.5.2 Patient Management: `PatientManagement/Index.vue` + `ManagePatientModal.vue`
**A. Identification**
- Routes: `/patients` (`patient.management.*`), behind `permission:patient_management` (default: Super Admin, Director, Physician, Dentist; **not** Nurse).
- Controller: `PatientManagementController@index|update|resetPassword|sendActivationLink`. `sendActivationLink` also has `throttle:6,1`.

**B. UI**
- Search box.
- Filter `Dropdown`: Type, Department, College, an active-count badge, and "Clear filters".
- Sort select.
- Table: Type, ID, Name, Email, College, Manage.
- Empty row: "No patients match your search or filters."
- `Pagination`.
- **Modal:**
  - Status (Active / Deactivated), names, M.I., suffix, birthdate, email.
  - Student-only: `CollegeSelect`, department, program, `StudentRoleFields`.
  - Employee-only: `DepartmentSelect`.
  - Either an activation-link block (pending accounts) or a change-password form with a `ConfirmDialog`.

**C. Implementation (this is the reference implementation for server-side search)**
- **Search:**
  - **300 ms debounce** (`setTimeout`), then `router.get(index, query, {preserveState, preserveScroll, replace, only:['patients','filters','filterOptions']})`.
  - The page param is omitted, so any change **resets to page 1**.
  - Backend matching:
    - `LOWER(first_name||' '||last_name) LIKE` with `% _ \` escaped (`ESCAPE '\'`).
    - Partial ID match: `CAST(id AS VARCHAR(20)) LIKE`.
    - **Exact** `email_hash` match when the term contains `@`. Partial email search is impossible because emails are encrypted.
  - Name matching works in "first last" order only.
  - Validation: `search nullable|max:255`.
- **Data source:** `rosterQuery()` is a `UNION ALL` of students (left-joined to colleges) and employees (left-joined to departments), wrapped with `fromSub`.
- **Filters:**
  - Single-select and applied immediately on `@change`, preserved in the URL.
  - Rules: `type in:student,employee`; `department` exact match (student free text or employee canonical name); `college_id` integer.
- **Sort:** whitelist `SORTS` = `name_asc` (default), `name_desc`, `registered_*`, `updated_*`. Tie-break on `type, id`.
- **Pagination:**
  - `paginate(PER_PAGE=12)->withQueryString()`, with no page-size options.
  - Rows whose model is missing are logged and skipped, so a page can show fewer than 12.
- **Update:**
  - Sent with `form.patch` (`only:['patients']`).
  - Rules come from `PatientProfileSetup::profileRules()`, plus `birthdate nullable|before:today`, `is_active required|boolean`, and for students `CollegeField` (active college or the current one), `department`, `program`.
  - Email is lower-cased and must be unique via `email_hash` across both rosters.
- **Reset password:** 422 while the account is pending activation (`must_change_password`).
- **Activation link:**
  - 422 if the account is already activated or has no email.
  - `ActivationInvite::sendNow` sends a `URL::temporarySignedRoute('patient.activate', +7 days)` link and logs the send.
- **Deactivation:** saved with the form, with no separate confirmation.

**D. Rules**
- `{type}` must be `student` or `employee`, otherwise 404.
- Inside the page any `patient_management` holder (including dentists and physicians by default) can edit identity, email, active status and passwords.
- **Gap (verified):** patient deactivation does **not** block patient login. `PatientLoginRequest::authenticate` (L57) calls `Auth::guard()->attempt([number, password])` with no `is_active` condition, and no middleware checks patient `is_active`.

**F. Observations**
- The table has no Status or Department column and no pending-activation badge.
- "Clear filters" does not clear the search box.
- The Department filter list mixes free-text student values with canonical employee department names.

#### 3.5.3 System Settings shell: `SystemSettings/Edit.vue`
**A. Identification**
- Routes: `/system-settings` (`system.settings.*`), behind `permission:system_settings` (default: Super Admin, Director).
- Controller: `SystemSettingsController@edit|update|storeAcademicTerm|updateAcademicTerm|storeAcademicPeriod|destroyAcademicPeriod`.
- Hosts four sections: `ClinicBranchesSection` (rendered only when the `clinics` prop is non-null, i.e. the viewer holds `clinic_management`), `SymptomManagementSection`, `OutbreakSymptomEligibilitySection`, `PopulationMasterlistSection`.

**C. Implementation**
- **Props:**
  - `outbreakAttackRateThreshold` (`Setting::get`, default 5.0).
  - `academicTerms` with their periods.
  - `clinics` (or null), `clinicServices`, `bodyRegions`.
  - `masterlistDepartments`, `masterlistColleges`.
  - Flash: `masterlistPreview`, `masterlistImportResult`.
- **Attack-rate threshold:**
  - `useForm`, number input `step=0.1`, range 0–100.
  - Nothing happens if the value is unchanged. Otherwise a `ConfirmDialog` explains the effect, then the form submits.
  - Backend rule `required|numeric|min:0|max:100`, stored with `Setting::set`.
  - `settings.key` is a unique varchar(64).
- **Academic terms:**
  - Table with a "Set active" button: `router.patch({is_active:true})`, **with no confirmation and no processing guard**.
  - Add form: `school_year` and `semester` are free text (`max:255`); `end_date` must be `after:start_date`.
  - Making a term active deactivates all others inside a transaction.
- **Academic periods:** the backend routes exist, but **no Vue code calls them**. Periods are unreachable from the UI.

**D. Rules not enforced:**
- Terms may overlap, and (school_year, semester) is not unique.
- A period's dates are not checked against its term's dates.
- Terms cannot be edited or deleted.
- APE does **not** use academic terms. It uses `App\Support\AcademicYear::current()`, a June-start calendar year.

**F. Observations**
- Term dates are shown as raw ISO strings.
- Only the threshold form shows success text (`recentlySuccessful`).

#### 3.5.4 Clinic Branches section: `ClinicBranchesSection.vue` → `ClinicManagementController`
**A. Identification**
- Routes: `POST/PATCH/DELETE /clinics`, behind `permission:clinic_management` (default: Super Admin only).
- Because the section only renders inside System Settings, using it in practice requires both `system_settings` and `clinic_management`.

**C. Implementation**
- **Add:**
  - `name required|max:255|unique:clinics`.
  - New clinics get `is_active=true` and `services = Clinic::SERVICES` (Cleaning, Pasta, General).
  - Success/error toasts.
- **Status toggle:** `ConfirmDialog` with a processing guard.
- **Edit (`Modal`):**
  - Fields: name, `is_active`, `accepts_appointments`, services checkboxes.
  - Rules are all `sometimes`; `services.* in:Clinic::SERVICES`.
- **Delete:**
  - `ConfirmDialog` with cancel label "Keep it". **No `:processing` prop**, so the confirm button can be clicked repeatedly.
  - Hard delete.

**D. Rules and risks**
- `clinic_id` FKs elsewhere are `nullOnDelete`, but `clinic_branch` **name strings** on staff and appointments are not updated on rename or delete.
- `Clinic::idForBranch()` appends " Clinic" to a name that lacks the suffix, so a branch named e.g. "Annex" would never resolve to a `clinic_id` (inferred).
- Nothing prevents deleting or deactivating a branch that still has staff, stock or appointments.

#### 3.5.5 Symptom Management section: `SymptomManagementSection.vue` → `SymptomManagementController`
**C. Implementation**
- **Search:**
  - Raw `fetch` with a **250 ms debounce**. There is **no AbortController or request token**, so responses can arrive out of order.
  - Inputs: region select, name search, "Show all", "Needs review only".
  - Nothing is fetched until there is a region, a query or "Show all".
  - Backend `SymptomCatalogService::search`:
    - Validation: `body_region_id exists`, `q max:100`, `all boolean`.
    - `LOWER(name) LIKE` (wildcards **not escaped**).
    - Region filter = symptoms linked to the region OR systemic. Inactive symptoms are included.
    - **`limit(50)`**, with no pagination.
  - **"Needs review"** (inactive, not systemic, no regions) is filtered **client-side over those 50 rows**, so matching symptoms beyond the first 50 never appear.
- **Edit:**
  - Reuses `Clinical/AddSymptomModal` in PATCH mode.
  - Rules: `name required|max:255`. `assertAssignable` requires the symptom to be systemic or have at least one region.
  - A unique `normalized_name` violation becomes a 422.
- **Activate / Deactivate:**
  - `ConfirmDialog` with `processing`.
  - Activation re-checks `assertAssignable`.
- There is no create path here. Symptoms are created from Triage or by an import command.

**F. Observations**
- `<label>`s are not linked to their inputs.
- The 50-row cap is never shown to the user.

#### 3.5.6 Outbreak Symptom Eligibility section ⚠️UNCOMMITTED
**C. Implementation**
- **Search:**
  - `fetch` with a 250 ms debounced `watch` → `OutbreakSymptomEligibilityController@index`.
  - Reads `analytics_dim_symptom` with `LOWER(name) LIKE` (not escaped), **`limit 200`**.
  - Status: `unreviewed` when `reviewed_at` is null; otherwise `eligible` or `excluded` according to `is_tracked`.
  - "Needs review only" filters client-side, with the same truncation risk as Symptom Management.
- **Eligible / Exclude buttons:**
  - Per row, disabled while that row is pending. No confirmation.
  - Backend: `is_tracked required|boolean`; sets `reviewed_at` and `reviewed_by = users.id` (no FK).
  - The row is patched in place and a toast is shown.
- A row cannot be returned to "unreviewed".

#### 3.5.7 Population Masterlist section: `PopulationMasterlistSection.vue` → `MasterlistController`
**C. Implementation**
- Has its own `<input type=file>` and does **not** use `CsvImportPanel`.
- **1. Preview** (`POST masterlist/preview`, `forceFormData`):
  - Backend rules: `file mimes:csv,txt|max:5120`, `unit_type in:office,college`.
  - Parsed by `CsvImportService`:
    - Header names must match exactly (headers are not lower-cased).
    - Per row: name `required`, `population required|integer|min:0`.
  - Names are normalised by `MasterlistNameNormalizer` (quotes, parentheses, `&`→"and", lower-case), then matched to a canonical department/college or a `MasterlistAlias`.
  - The result is cached as `masterlist-import-preview:{uuid}` for 15 min and flashed as `masterlistPreview`.
  - **Gaps:**
    - Rows that fail validation are dropped silently (`preview()` ignores `errors`), so a malformed file shows 0 matches with no explanation.
    - The CSV `term` column is never used.
    - A row with extra cells causes a 500.
- **2. Review:**
  - Matched and unmatched tables, a grand total, and an optional "expected total" with a client-side mismatch warning.
  - Each unmatched row can be mapped to a unit.
- **3. Commit:**
  - `ConfirmDialog`, then `token required`, `term required|max:255`. An expired token returns 422.
  - Writes `population`, `population_source`, `population_term` and `population_updated_at`, then runs `AnalyticsRefreshService::syncAffiliations()`.
  - **Not wrapped in a transaction.** The token is **not tied to the user** who created the preview.
- **4. Manual single-unit edit:**
  - `ConfirmDialog` showing the old and new values. `population integer|min:0`.
  - An override **cannot be reset to null**.
- **5. Alias:**
  - Rules: `alias_name required|max:255`.
  - The DB has a unique index on `(alias_name, unit_type)` but there is **no duplicate validation**, so a duplicate alias produces a generic 500.
  - After an alias is saved, the redirect drops the flash-only preview, so **the preview disappears and the file must be uploaded again** (inferred).
- No success toasts. File inputs are not reset after preview. Errors other than `file` are not displayed.

#### 3.5.8 APE Compliance (staff): `ClinicStaff/ApeCompliance/Index.vue`
**A. Identification**
- Routes: `/ape-compliance/*`, behind `permission:ape_compliance` (default: Super Admin, Director, Physician).
- Controller: `ClinicStaff\ApeComplianceController`.
- Frontend: `Components/Ape/{ApeDetailModal ⚠️, ApeLabTestCard, ApeFilePreviewModal}`, `composables/useApeCompliance.ts`, `useApeFeedback.ts`, `fileValidation.ts`.

**B. UI**
- Header: "Academic Year X". There is **no year picker**; a different year is only reachable via `?academic_year=`.
- Employee / Student Assistant tabs.
- Three stat cards.
- Search box ("Name, ID, or Department") and status pills: All / Not started / Pending / Cleared.
- Table: ID, Name, Department, Status (`StatusBadge`), Docs uploaded/required. Rows are clickable `<tr>`s.
- `Pagination`.
- **Detail modal:**
  - Required-test cards.
  - "Add test", shown only when `canManageTests`.
  - Physician remarks with a confirm step.
  - Past records, collapsible.
  - "Clear … for AY" button.

**C. Implementation**
- **Search:**
  - **300 ms debounce**, then `router.get(…, {preserveState, preserveScroll, replace, only:['records','filters']})`. Resets to page 1.
  - Backend:
    - Validation: `tab in:employee,student`, `search max:255`, `status in:all,not_started,pending,cleared`.
    - `academic_year` is **not validated**; it defaults to `AcademicYear::current()`.
    - Matching: escaped `LIKE` on full name ("First M. Last Suffix"), `CAST` number, and department (employees) or `student_assistant_department` (students).
- **Population:** all employees, or students where `is_student_assistant`. Neither query filters on `is_active`.
- **Status filter:** `whereExists` on `ape_records`. Not started = NOT EXISTS.
- **Pagination:** `paginate(15)->withQueryString()`, ordered by last name, first name, number.
- **Stats:**
  - Cover the whole population across both tabs.
  - `pending = total − cleared`, so it includes not-started people.
  - Stats are excluded from `only` and are **not refreshed after a clear**.
- **Detail (`show()`, JSON):**
  - For the current year, `ApeRecordProvisioner` **creates the record and default tests on GET** (transaction plus `lockForUpdate()->firstOrCreate`).
    - Default tests for employees: CBC, chest X-ray, urinalysis, fecalysis.
    - Default tests for student assistants: CBC, chest X-ray.
  - `refreshDetail()` uses a request token to ignore stale responses.
- **Add test:**
  - Gated by **role** (`authorizeTestManagement`: physician, director, super_admin), and mirrored on the frontend from `auth.staff.role`.
  - `test_type` must be in `TEST_TYPES` (+CT scan). The DB enforces unique `(ape_record_id, test_type)`.
  - There is **no removal route** ("can't be removed once added").
- **Upload:**
  - Client: `checkFile` allows pdf/jpg/jpeg/png up to 10 MB.
  - Sent by **axios** multipart with a progress bar and `AbortController`.
  - Server: `mimes:pdf,jpg,jpeg,png|max:10240`.
  - `ApeDocumentUploader` encrypts the file and stores it at `ape/{record}/{hash}` on `config('ape.documents_disk')`. Its `updateOrCreate` **resets the review**, then deletes the old file. A 413 is mapped to a friendly message.
- **Review:** `reviewed required|boolean`; 422 if there is no document. Sets `reviewed_by = clinic_staff.id`.
- **Remarks:**
  - `nullable|string` with **no max**, stored as an `encrypted` cast.
  - After saving, `detail` is not refreshed, so Save stays enabled (inferred).
- **Clear:**
  - `canBeCleared()` requires at least one test, and every test must have a reviewed document.
  - Sets `cleared`, `cleared_at`, `cleared_by`.
- **Download:** `ApeDocumentStorage::response()` decrypts, sniffs the MIME type with finfo, and serves `inline` with `nosniff`.
- **Errors:**
  - Inline feedback from `useApeFeedback`, auto-dismissed after 6 s, because toasts render behind the modal.
  - One shared `isSubmitting` flag is used for every request.

**D. Rules**
- Status flow: `pending` → `cleared`, only via `clear()`.
- **`STATUS_INCOMPLETE` is never assigned.**
- **Clearance is never revoked.** After a record is cleared, deleting or replacing documents or un-reviewing them leaves it `cleared`.
- Review, delete and clear need only `ape_compliance`. Only adding a test is role-gated.
- **Database:**
  - `ape_records`: unique `(student_number, academic_year)` and `(employee_number, academic_year)`.
  - `ape_required_tests`: unique `(ape_record_id, test_type)`.
  - `ape_documents`: unique `ape_required_test_id`, so one document per test.

**F. Observations**
- Clickable `<tr>` rows have no keyboard access.
- The stat label "Pending / Incomplete" includes people who have not started.

#### 3.5.9 APE Compliance (patient): `Patient/ApeCompliance.vue`
**A. Identification**
- Routes: `/{student|employee}/ape-compliance/*` → `Patient\ApeComplianceController` (uses the `ResolvesPatient` trait).
- The nav item appears only when `apeEligible` is true: all employees, and students who are student assistants.

**C. Implementation**
- `index` returns 403 for ineligible patients and **provisions the current-year record on GET**.
- Page: `ApeLabTestCard`s with `can-review=false`, and a "{n} of {m}" counter.
  - The counter actually counts **uploaded** documents, not reviewed ones.
- Upload, download and delete check ownership (`ownsRequiredTest`) and use the same file rules as the staff side.

**D. Gaps**
- Ownership is checked per record, not per year, so a patient can modify **past-year** records by id.
- Documents can be replaced or deleted after review or clearance. Neither the UI nor the backend prevents it.

### 3.6 Inventory module

**Shared backend facts (all inventory pages)**
- Route group `routes/web.php:177-207`: `auth` + `permission:inventory`.
- Branch resolution: `InventoryController::currentClinicId()` → `null` for global staff, else `clinic_id ?? 0` (0 ⇒ branch staff with no clinic see only shared items).
- Two scoping layers:
  - `App\Models\Scopes\ClinicScope` is a global scope on `InventoryItem` and `InventoryTransaction` only (not on `InventoryBatch` or `InventoryTransfer`). It is skipped for SUPER_ADMIN and global staff; otherwise it filters to `clinic_id = staff.clinic_id OR clinic_id IS NULL` (shared items).
  - `InventoryItem::scopeForBranch($clinicId)` applies the same filter again in the controller.
  - `InventoryItem` uses `SoftDeletes`, so route-model binding of `{item}` 404s for other-branch or trashed items.
- `clinic_id` is derived in `saving` hooks on `InventoryItem` and `InventoryTransaction` from `Clinic::idForBranch(clinic_branch)`.
- Stock status (`InventoryItem::statusLabel`) is computed in PHP and not stored:

  | Condition | Status |
  |---|---|
  | qty ≤ 0 | `out_of_stock` |
  | qty ≤ critical_threshold | `critical` |
  | qty ≤ 2×threshold | `low_stock` |
  | otherwise | `in_stock` |
- Stock engine `App\Services\InventoryStockService`. `items.quantity` is a **denormalised cache** of the batches.

  | Method | Behaviour |
  |---|---|
  | `distribute()` | Locks the item and sums batches with `quantity_remaining > 0`; if short, throws `ValidationException` on `quantity` ("Insufficient stock for X. Available: N."). Then locks the batches and draws **FEFO** (`ORDER BY expiry_date IS NULL, expiry_date ASC, received_on`), splitting across batches, and returns a batch breakdown. Clinical dispensing uses the same method (`ClinicalTriageController` ~L338-350, ~L472-478). **Expired batches are not excluded.** |
  | `receive()` | Locks the item, creates a batch (received = remaining = qty), then calls `recalculate()`. |
  | `recalculate()` | Sets `items.quantity = SUM(remaining>0)` and `items.expiry_date = MIN(expiry_date)`. |
- Transfer state machine (`InventoryTransfer`): `pending` → `received` only.
  - Source stock is deducted when the transfer is created; the destination receives batches only on confirm.
  - No cancel, reject, partial-receive, or return path.
- DB constraints:
  - `inventory_items`:
    - unique `(item_code, clinic_id)` (`2026_10_07` migration). Postgres treats NULLs as distinct, so shared items have no DB uniqueness, and the index ignores `deleted_at`.
    - no CHECK ≥ 0 on `quantity`, `beginning_balance` or `critical_threshold`.
    - `description` varchar(255).
    - FK `clinic_id` nullOnDelete.
  - `inventory_batches`: FK to item, cascade delete. Indexes on (item, expiry_date) and (item, quantity_remaining).
  - `inventory_transfers`:
    - `source_clinic_id` and `destination_clinic_id` have **no FK**.
    - `status` string(16), default `pending`, no CHECK.
    - index on (destination_clinic_id, status).
- **No inventory feature tests** were found in `tests/`.

#### 3.6.1 Inventory Dashboard
**A.** KPI overview of stock.
- Route: `GET /inventory/dashboard` (`inventory.dashboard`).
- Handler: `InventoryController@dashboard` (L51-131).
- Page: `Pages/ClinicStaff/Inventory/Dashboard.vue` (ClinicStaffLayout). Landing page for the `inventory` permission.

**B.**
- 4 KPI cards: Total Items In Stock, Critical Stocks / Low Supplies, Received This Month, Distributed This Month.
- "Used Supplies Trend": top 5 items by distributed quantity over the last 30 days, drawn as **CSS bars** (no chart library).
- "Critical Stock Alerts" list with progress bars.
- "Recent Transactions" table (last 6).
- Uses `StatusBadge` + `statusTones.ts`, `AppIcon`, `LayoutTeleport`.
- Empty states are plain `<p>`/`<tr>` text, not `EmptyState`.

**C.** Read-only page: no search, filter, sort, pagination or forms.
- All data comes from Inertia props computed server-side:
  - `InventoryItem::forBranch()->get()` loads every item.
  - Month sums use `whereMonth/whereYear(occurred_on)`.
  - The trend uses `occurred_on >= now()-30d`, grouped by item, `limit 5`.
  - Recent transactions are `orderByDesc(occurred_on, id)`, `limit 6`.
- Branch staff transactions are filtered by `where clinic_id`, so shared-item transactions (clinic_id null) are excluded for them.

**D.**
- `healthyItemsCount = total − critical`, so `low_stock` items count as healthy.
- The "Critical Stocks / Low Supplies" card excludes low_stock despite its label.
- Alert progress bars compare quantity against `beginning_balance` (Vue L251), not `critical_threshold`.

**E.**
- Props: `summary`, `usedSuppliesTrend`, `criticalAlerts`, `recentTransactions`.
- Models: InventoryItem, InventoryTransaction (+`item`).
- Transactions of soft-deleted items render "Unknown item" because the relation excludes trashed rows.

**F.**
- "Total Items In Stock" counts every item, including out-of-stock ones.
- "Received" includes receipts created by transfer confirmations.
- For global staff each transfer counts both as distributed and as received.
- Trend list rows are keyed by `row.name`, so duplicate names across branches produce duplicate Vue keys.

#### 3.6.2 Items Record ⚠️UNCOMMITTED (diff = label `for`/`id` accessibility only)
**A.** Masterlist with create/edit/delete, a batch viewer and CSV import. Page: `Pages/ClinicStaff/Inventory/ItemsRecord.vue`.

| Route | Method | Purpose |
|---|---|---|
| `inventory.items.index` | `itemsIndex` | page |
| `inventory.items.store` | `itemsStore` | create item |
| `inventory.items.update` | `itemsUpdate` | edit item |
| `inventory.items.destroy` | `itemsDestroy` | delete item |
| `inventory.items.batches` | `itemBatches` | batch list (JSON; also used by Distribute) |
| `inventory.items.import` | `itemsImport` | CSV import (`ImportCsvFileRequest`) |
| `inventory.items.import.template` | `CsvTemplateController@inventoryItems` | CSV template |

**B.**
- Top bar buttons: "Import CSV" and "Add New Item".
- Search input; Category and Status native `<select>` filters.
- Table; clicking a row opens the **View/Item Details modal** with a batch table.
- Row actions: pencil (edit) and x-circle (delete). These are icon-only buttons with **no `aria-label`/`title`**.
- Footer reads "Showing X of Y items".
- Modals (`Modal.vue`): Import, Add, Edit, View. Delete uses `ConfirmDialog` with `tone=danger`.
- Not used on this page: `Pagination`, `EmptyState`, `SelectInput`.

**C. Implementation**
- **Search:**
  - Client-side `computed filteredItems` (L93-116). Case-insensitive substring `includes` on `name` and `item_code`.
  - No debounce, no URL state, and the search is lost on reload.
- **Pagination:** none. All branch items are loaded at once (`serializedItems()` → `->get()`), with eager-loaded batches where remaining > 0.
- **Filters:** single-select and applied immediately.
  - Category options are hard-coded (All, Medicine, Dental Supply, First Aid, Equipment, PPE) and matched **case-sensitively**. Seeded/legacy rows use lowercase `medicine`/`supply` (`InventoryItemSeeder`, migration default), so they only appear under "All", and the Edit select shows no match for them.
  - Status options are All, In Stock, Critical, Out of Stock. "In Stock" also matches `low_stock`, and there is no "Low Stock" option even though that badge exists.
- **Sorting:** fixed server `orderBy('item_code')`; no column sorting.
- **Table:**
  - Columns: Code, Name+unit, [Branch for global staff], Category, Beginning Balance, Current Balance (% bar vs beginning_balance), Status, Expiry (nearest batch + "+N more"), Actions.
  - **Bug:** for global users the header order is Branch then Category, but the body renders Category then Branch (L351-359 vs L381-392).
  - The empty row uses `colspan="8"`, but there are 9 columns for global staff.
- **Add form** (`useForm`):
  - Fields: `item_code`, `category` (default 'Medicine'), `name`, `unit`, `beginning_balance` (0), `critical_threshold` (0).
  - An optional "existing item" picker from the `catalog` prop pre-fills the fields (`pickCatalogItem`).
  - Frontend validation is only `min="0"`.
  - Backend `validateItem`:
    - `item_code`: `required|string|max:50|unique(inventory_items,item_code)` scoped to the current clinic (or `IS NULL`).
    - `category`: `required|max:50` (free text).
    - `name`: `required|max:255`.
    - `unit`: `nullable|max:50`.
    - `beginning_balance`, `critical_threshold`: `required|integer|min:0`.
  - Store sets `clinic_branch` from the staff member (global staff create a *shared* item) and `quantity = 0`. No batch is created; stock must come from Receive, and `beginning_balance` is informational.
- **Edit form** (`editForm.patch` → `itemsUpdate` L163-177):
  - Same rules, with uniqueness scoped to the item's own clinic.
  - `item_code` can be changed, which breaks future cross-branch matching (inferred).
  - Branch staff can edit **shared** items that every branch sees.
  - The Edit modal shows `InputError` only for item_code, category and name. A cleared number field fails `required|integer` silently.
- **Duplicate-submit prevention:**
  - Save buttons: `:disabled="form.processing"`.
  - Delete: `deletingItem` flag + ConfirmDialog `processing`.
- **Delete** (`itemsDestroy`):
  - Soft delete, with no checks for remaining stock or pending transfers.
  - Batches and transactions remain.
  - A pending transfer whose destination item is trashed 404s on confirm, so it is stuck.
  - The trashed code still blocks reuse (unique rule without a `deleted_at` filter, plus the DB index).
- **Batch viewer** (`openView`):
  - Raw `fetch(route('inventory.items.batches', id))` with no Accept header and no `response.ok` check. On a 403/404, `response.json()` rejects unhandled and the UI shows "No active batches".
  - Results are cached per item in `batchesByItemId` and never invalidated.
  - The endpoint also returns **exhausted** batches.
- **CSV import:**
  - Front end: `CsvImportPanel` (`useForm`, `forceFormData`), `accept=".csv,text/csv"`.
  - Request (`ImportCsvFileRequest`): `file required|file|mimes:csv,txt|max:5120`.
  - Processing (`CsvImportService::import`):
    - Normalises the header (BOM, NBSP, smart quotes).
    - A row with more cells than the header makes `array_combine` throw a ValueError, which surfaces as a 500 (inferred).
    - Per-row rules mirror `validateItem`, except `description` is `nullable|string` with no max, so a value longer than 255 characters fails at the DB.
  - Duplicate check: a code already seen in the file, or `InventoryItem::where('item_code')->exists()`. That check is scope-filtered and excludes trashed rows, so it can disagree with the DB unique index and cause a 500.
  - **No wrapping transaction**: a failure mid-file leaves earlier rows committed.
  - Result `{created, skipped, errors[{row, errors[]}]}` is flashed as `importResult` and passed as an explicit prop. This is the only success feedback on the page.
- **Multi-clinic catalog bug (verified):** `InventoryController.php:135` uses `withoutGlobalScope(AppModelsScopesClinicScope::class)`, with backslashes and import missing. It resolves to a non-existent class, so the scope is **not** removed and branch staff only see their own and shared codes in the "existing item" picker.

**D.**
- Frontend: `min=0` only.
- Backend validation: the rules above.
- Authorization: only `permission:inventory` plus scoped binding. No per-action policy, so any inventory user can delete.
- DB: see shared facts.

**E.**
- Props: `items` (id, item_code, name, category, clinic_branch, unit, beginning_balance, quantity, critical_threshold, expiry_date, status, batch_count, nearest_batch), `catalog`, `importResult`.

**F.**
- Only inventory page with search, filters or row actions.
- Add and Edit modals show different sets of `InputError`s.
- No highlighting of expired or near-expiry batches anywhere in the module.

#### 3.6.3 Receive Stocks ⚠️UNCOMMITTED (diff = label/id only)
**A.**
- Routes: `GET /inventory/receive` (`receiveIndex`), `POST /inventory/receive` (`receiveStore`).
- Both call `abortUnlessMainBranch()`, which returns 403 "Only the main branch can receive stock." unless the user is global or at ST Clinic. The nav item is hidden via `can_receive_stock`.
- Page: `Pages/ClinicStaff/Inventory/ReceiveStocks.vue`.

**B.**
- Form card with two parts: Supplier Information and Item Details.
- "Receipt History" aside (last 10).
- `ConfirmDialog` (tone primary) summarising item, qty, new balance and supplier.
- Live "New balance" preview.

**C.**
- The item picker is a native `<select>` of all items ("[code] name · qty unit on hand"). It has no search and **no branch label**, so global users see ambiguous duplicates.
- Form (`useForm`): `inventory_item_id`, `supplier_name`, `occurred_on`, `quantity`, `batch_number`, `expiry_date`.
  - `occurred_on` defaults to `new Date().toISOString().slice(0,10)`, the **UTC date**, which can be off by one locally.
  - Client gate: only item and quantity are checked before the ConfirmDialog opens.
- Backend rules (L272-279):

  | Field | Rule |
  |---|---|
  | `inventory_item_id` | `required|integer|exists:inventory_items,id` (ignores scope and soft delete) |
  | `supplier_name` | `required|max:255` |
  | `occurred_on` | `required|date` |
  | `quantity` | `required|integer|min:1` |
  | `batch_number` | `nullable|max:100` |
  | `expiry_date` | `nullable|date` |

  - No future-date, past-expiry or expiry-before-receipt rules, and no maximum quantity.
  - Duplicate batch numbers are allowed.
- Persistence (`DB::transaction`):
  1. Locked `findOrFail` (scoped).
  2. Create the `InventoryTransaction` (type receive). `clinic_branch` is the **staff's** branch, so it is null for global staff even when receiving into ST.
  3. `stock->receive()`.
- On success: quantity, batch, expiry and supplier are reset; item and date are kept.
- On a validation error the dialog stays open, the field errors are hidden behind it, and ConfirmDialog's `:error` is unused. Visual result NOT VERIFIED.
- Double submit: ConfirmDialog `processing`.

**F.**
- Same layout as Distribute, but no branch label on options.
- No `InputError` for batch_number or expiry_date.

#### 3.6.4 Distribute Stocks (+ transfer confirmation) ⚠️UNCOMMITTED (diff = label/id only)
**A.**
- Routes: `GET /inventory/distribute` (`distributeIndex`), `POST /inventory/distribute` (`distributeStore`), `PATCH /inventory/transfers/{transfer}/confirm` (`confirmTransfer`).
- There is **no main-branch restriction**: any inventory holder can distribute.
- Page: `Pages/ClinicStaff/Inventory/DistributeStocks.vue` (titled "Distribute Items").

**B.**
- Form with Transfer Route (destination clinic, date) and Item & Quantity (item, qty, "Remaining after", FEFO preview, Authorized By).
- "Distribution History" aside (last 10).
- Bottom list titled "Incoming Transfers" or "Pending Distributions", depending on `transferMode`.
- Two ConfirmDialogs: distribute, and confirm receipt. Only the receipt one uses `:error`.

**C.**
- The clinic list is `Clinic::orderBy('id')`, with **no `is_active` filter**, and it includes the item's own clinic. The server rejects that with "Choose a different clinic than the item's own branch."
- Item options are labelled "(Branch|Shared)".
- FEFO preview:
  - `watch(form.inventory_item_id)` calls `fetch(items.batches)`, with the same missing error handling as Items Record.
  - `fefoPreview` mirrors the server ordering but omits the `received_on` tie-break, so the preview can differ from the actual draw.
  - Batches are not re-fetched after a submit.
- A negative "Remaining after" turns red but **does not block** submission; the server rejects it with a 422 on `quantity`.
- Backend rules (L350-356):

  | Field | Rule |
  |---|---|
  | `inventory_item_id` | `required|exists` |
  | `destination_clinic_id` | `required|exists:clinics,id` |
  | `authorized_by` | `required|max:255` (free text, not linked to a user) |
  | `occurred_on` | `required|date` |
  | `quantity` | `required|integer|min:1` |
- `distributeStore` steps:
  1. Scoped `findOrFail` of the source item.
  2. Same-clinic check.
  3. `DB::transaction`:
     1. `stock->distribute()` (FEFO deduction with locks).
     2. `firstOrCreate` the destination item by `(item_code, destination clinic_id)`.
     3. Create an `InventoryTransfer` with status pending and `batch_breakdown`.
     4. Create the source `distribute` transaction.
- **Verified bug:** `InventoryController.php:369` uses the same malformed `AppModelsScopesClinicScope` reference, so `ClinicScope` stays on. Effect for branch-scoped staff (inferred, not executed):
  - `firstOrCreate` cannot see an existing destination-branch item.
  - The first transfer of an item to a branch works.
  - The next transfer of the same item to the same branch tries to INSERT a duplicate and violates `inventory_items_code_clinic_unique`. The user sees the generic 500 "Something went wrong".
  - Line 420 (`confirmTransfer`) uses the correct `\App\Models\Scopes\ClinicScope`.
- `confirmTransfer`:
  - 403 unless the user is global or at the destination clinic.
  - The "already confirmed" check runs on the route-bound model **before** the lock. The row is re-read with `lockForUpdate` but its status is **not re-checked**, so two concurrent confirms could both add stock (inferred).
  - For each breakdown entry: a receive transaction ("Transfer from …", dated today) plus a new batch that keeps the original batch number and expiry.
  - Then sets `received`, `received_by` (a user-name string) and `received_at`.
- `distributionTransfers` modes:

  | Viewer | Mode | Pending transfers shown |
  |---|---|---|
  | Main-branch staff | outgoing | `source = own clinic` |
  | Global staff | outgoing | all |
  | Other branch staff | incoming | `destination = own clinic` |

  - Confirm buttons render only in incoming mode, so **main-branch staff never see transfers sent to ST**, and **global staff cannot confirm from the UI** even though the backend allows it.
  - Per-row `confirmingTransferId` disables a button while its request is in flight.

**F.**
- On a validation error (e.g. insufficient stock) the distribute dialog stays open and the error renders behind it.
- History rows show destination and authoriser, not batch details.

#### 3.6.5 Inventory module observations
- **No success feedback anywhere:** `back()->with('success', …)` is never shared (§1.4) and no inventory page calls `useToast`.
- Both batch fetches use raw `fetch` without error handling.
- Categories disagree across layers: fixed list in the UI, free text in the backend, lowercase values in seed data.
- No date bounds on any form, and default dates use the UTC calendar date.
- The module has no server-side search or pagination; history lists are capped at 10, dashboard lists at 5–6.

### 3.7 Analytics, Drill-through and Reports module

**Shared facts**
- Timezone: `config/app.php` uses Asia/Manila, and the scheduler does too.
- Charts: ApexCharts, loaded lazily through `defineAsyncComponent` in `Components/Analytics/EpidemicLineChart.vue`. **No report page draws a chart.**
- Default `overview` holders: Super Admin, Director, Nurse. Physicians and dentists do **not** get the dashboard.
- Default `reports` holders: all five staff roles.

**Analytics star schema** (migration `2026_10_18_000001`, `App\Support\Analytics\AnalyticsTables`)
- Tables:
  - Dimensions: `analytics_dim_date`, `analytics_dim_affiliation`, `analytics_dim_symptom` (`is_tracked`), `analytics_dim_branch`, `analytics_dim_staff`, `analytics_dim_patient` (`masked_id`).
  - Facts: `analytics_fact_consultation`, `analytics_fact_consultation_symptom`.
- How the tables are kept current:
  1. Inline: `App\Observers\StudentAppointmentAnalyticsObserver` (`ShouldHandleEventsAfterCommit`). Failures are logged and swallowed.
  2. Every 30 min: `analytics:refresh` runs `RefreshAnalyticsJob`, which calls `refreshRecent(days=2)` (`WithoutOverlapping`, tries 3, timeout 300).
  3. Full rebuild: `AnalyticsRefreshService::rebuild()`.
- Dashboard responses are not cached. Provenance shown to users is `max(refreshed_at)` / `max(consulted_at)`.

**Case definition** (`AnalyticsRefreshService::refreshPatientRows`)
- Only **completed, non-dental** consultations with **tracked** symptoms count.
- Repeat visits for the same patient and symptom within 7 days (`EPISODE_WINDOW_DAYS`) count as one case.
- Follow-ups (rows with `parent_appointment_id`) never count.
- Consultation date = `appointment_date ?? scheduled_at ?? created_at`.

**Outbreak rule** (`App\Services\Analytics\OutbreakThreshold`, mirroring `OutbreakDetectionService` constants)
- threshold = `max(mean + 3·SD of previous 7 daily counts, 3)`, using population SD.
- A day "trips" when count ≥ 3 **and** count ≥ threshold.
- In `AnalyticsQueryService::clusters()`, a tripped symptom×unit series is a **Warning**. It becomes **Outbreak** only after staff confirm it, or **Dismissed** if staff dismiss it.
- Review rows are keyed by `OutbreakReview::keyFor` = `symptom|unit_type|lower(unit_name)|patient_type|episode_start`, with a DB unique index on those 5 columns.

**Attack rate**
- Formula: `min(100, round(cases/population×100, 1))`.
- The tile ranks only units that are not "Unassigned", have ≥3 cases, and have a masterlist population.
- Threshold: `Setting outbreak_attack_rate_threshold` (default 5.0, editable 0–100 in System Settings).
- Population: masterlist value on `colleges`/`departments` if set, otherwise the live count of enrolled active accounts.

**Legacy alert pipeline (diverges from the dashboard)**
- `outbreak:analyze` (every 30 min) runs `ProcessOutbreakAnalysisJob`, which calls `OutbreakAnalyticsService::calculateAttackRates()`.
- That code reads **live** tables, covers **students only**, and counts **any completed visit** as a case. It ignores symptom tracking, the dental exclusion and the episode rule.
- When it trips, it fires `OutbreakThresholdExceededEvent`. The queued listener `NotifyClinicAdminsOfOutbreak` sends `OutbreakAlertNotification` (database + mail) to active super_admin/director users. Repeat alerts are de-duplicated by Cache key `outbreak_analytics:alerted_areas` (7-day TTL).
- **Emailed alerts can therefore disagree with dashboard figures.**
- The listener is registered explicitly in `AppServiceProvider::boot`. Whether event discovery also registers it a second time is NOT VERIFIED.
- `OutbreakDetectionService::detectAnomalies()` has no caller.

#### 3.7.1 Outbreak Analytics Dashboard (`/dashboard`)
**A. Identification**
- Routes:
  - `GET /dashboard` → `ClinicStaffDashboardController::__invoke`
  - `GET /dashboard/epidemic-curve` → `epidemicCurve`
  - `GET /dashboard/consultations-today` → `consultationsTodayBreakdown`
  - `POST`/`DELETE /dashboard/outbreak-reviews` → `OutbreakReviewController` (validated by `StoreOutbreakReviewRequest`)
- Access: `permission:overview`.
- Page: `Pages/ClinicStaff/Dashboard.vue` (title "Outbreak Analytics"). It is the landing page for `overview` holders.
- Data is always university-wide. The `clinicBranch` prop is sent but never declared in the Vue page.
- The controller comment (L25-27) says physicians and dentists see the dashboard; with default permissions that is no longer true.
- **`/dashboard/epidemic-curve` is dead:**
  - No frontend code calls it.
  - It returns `OutbreakAnalyticsService::getConditionTrend()`, which reads live `student_appointments` (90 days, top 5) and ignores filters.
  - The chart the page actually shows uses the Inertia prop `epidemicCurve`, built by `AnalyticsQueryService::epidemicCurve`.

**B. Components**
- **`AnalyticsFilterBar`:**
  - Day window: 3D/7D/14D/30D, plus Prev/Current/Next shifting.
  - Patient type `<select>`.
  - `FilterMultiSelect` pickers for College/office (grouped), Symptom, Branch and Source.
  - `InfoTip` help icons and removable `FilterChips`.
- **`OutbreakStatusStrip`:** quiet/amber/red banner with chips. Its "Review" button calls `clustersCard.openWithStatus('Warning')`.
- **Five KPI tiles:** Consultations Today, Cases, Active Outbreaks (shows pending-warning count), Attack Rate Alert, Active Staff (`last_seen_at` within 5 min).
  - Every tile except Active Staff opens an `AnalyticsDetailModal` (a wrapper around `Modal.vue`).
  - Detail bodies: `ConsultationsTodayDetail`, `CasesDetail`, `ActiveOutbreaksDetail`, `AttackRateAlertDetail`.
  - Each tile has a `WidgetInfo` popover (provenance + definition) and a `MetricGlyph` icon.
- **`EpidemicCurveChart` → `EpidemicLineChart` (ApexCharts):**
  - Top 5 / Top 8 / All selector. "All" equals Top 8 because the server caps the series count.
  - Clicking a legend entry isolates that series and writes `?isolate=` to the URL.
  - Dashed "seven-day mean" and "threshold" annotations, hidden while a series is isolated.
  - Zoom; clicking a point opens a drill-through for that day and symptom.
  - An `sr-only` data table for screen readers.
  - Loading skeleton driven by `router.on('start'/'finish')`; empty message from `emptyMessage()`.
  - Shared options live in `chartOptions.ts` (custom tooltip, HTML legend, own click hit-testing `resolveClick`/`attachChartClicks`, colour fixed per symptom via `symptomColor`).
- **`CasesByAffiliationCard`:** bar list (scroll area `max-h-80`); clicking a row drills through.
- **`SymptomClustersCard`:**
  - Shows a 5-row preview with Warning/Outbreak rows first.
  - Its modal adds search, a status filter, and Confirm/Dismiss (inline confirmation with an optional note) and Undo (`ConfirmDialog`).
- **`DrillThroughModal`:** see §3.7.2.
- There is no export or print on the dashboard itself.

**C. Implementation**
- **Filters:**
  - Every change runs an immediate Inertia visit via `useAnalyticsFilters.visit()`: `router.get` with `preserveState` + `preserveScroll`, **no `only`**, so every prop is recomputed.
  - There is no debounce and no Apply button. Each checkbox toggle in a multi-select triggers a full visit.
  - The URL is synced with `key[]=value` (`toSearchParams`).
  - Different filters combine with AND; values within one filter combine with OR. College, department and unit together form one OR group (`AnalyticsQueryService::applyCommon`).
- **Server-side filter sanitising** (`App\Services\Analytics\AnalyticsFilters::fromRequest`). Invalid values are dropped silently (never a 422):

  | Parameter | Accepted values |
  |---|---|
  | `days` | 3, 7, 14 or 30 (default 7) |
  | `shift` | ≤ 0; **no lower bound** |
  | `type` | `student` or `employee` |
  | `unit` / `college` / `department` / `branch` | numeric ids, de-duplicated |
  | `symptom` | squished strings ≤100 chars, at most 50 values |
  | `source` | subset of `online`, `walk_in` |
- **Window:** `[today + shift·days − (days−1), today + shift·days]`, computed with `CarbonImmutable::today()`. "Consultations Today" ignores both the window and the symptom filter.
- **Data loading:**
  - All props are eager (no deferred or lazy props).
  - Exception: the Consultations Today breakdown is fetched lazily with `fetch` (`Accept: application/json`) when its modal opens, with loading and error states.
  - After a review, the page calls `router.reload({only:['clusters','tiles']})`. Because the props are not closures, the server still computes all of them.
- **Reviews:**
  - `composables/useOutbreakReview.ts` sends `fetch` POST/DELETE with an `X-CSRF-TOKEN` header taken from the meta tag.
  - On failure the user sees "Could not save this decision."

**D. Rules**
- `StoreOutbreakReviewRequest`:
  - Required strings: `symptom`, `unit_type`, `unit_name`.
  - `patient_type` must be student or employee.
  - `episode_start`/`episode_end` must be dates.
  - `decision` must be `confirmed` or `dismissed`.
  - `note` max 2000.
- `authorize()` returns `true`, and the server never checks that the episode exists or actually tripped. Any `overview` holder can therefore create an arbitrary review row.
- `destroy` (Undo) is a **hard delete**, so the decision history is lost.
- The Attack Rate detail modal hard-codes the same 3-case floor (`MIN_CASES_FOR_RATE=3`) but does **not** exclude "Unassigned".

**F. Observations**
- The Attack Rate and Cases-by-affiliation info text says the population is "registered active accounts". The tile ranks **only** masterlist units, so the copy contradicts the logic.
- In `CasesDetail`, the by-symptom rows sum symptom-level counts and can exceed the consultation-level total shown in the header.
- The mean and threshold lines are computed on the daily **total**, but no total series is drawn, so the lines don't correspond to any plotted line.
- Prev can be clicked without limit (no lower bound on `shift`).

#### 3.7.2 Drill-through (`/dashboard/drill-through` page and `DrillThroughModal`)
**A. Identification**
- Handler: `AnalyticsDrillThroughController` (`index`, `export`, `record`).
  - `index` returns the Inertia page `ClinicStaff/DrillThrough`, or JSON when the request `wantsJson()`.
  - The dashboard uses `Components/Analytics/DrillThroughModal.vue`, which loads data with `fetch` + `Accept: JSON`, so the dashboard never navigates away.
  - The full page is for bookmarks and direct links.
- `record` requires **both** `overview` and `clinical_triage|consultation_dispensing`.

**B. UI**
- Table with 9 columns; 7 are sortable (Patient ID and Symptoms are not).
- Symptoms show as colour dots, with a follow-up badge.
- "Show full IDs" toggle, only when `canReveal`. While revealed, an amber banner says access is logged.
- "Export CSV" link.
- "Open record" column, only when `canOpenRecord`. It is an Inertia `<Link>` on the page and opens a new tab in the modal.
- The page shows `FilterChips` (with day/range chips); the modal shows none.
- Pagination: the shared `Pagination.vue` on the page; inline links in the modal.
- States: loading view, error with Retry, and empty ("No records match these filters.").

**C. Implementation**
- **Pagination:** server-side, 25 per page (`AnalyticsQueryService::drillThrough($perPage=25)` → `paginate()->withQueryString()`).
- **Sorting:**
  - Server-side, against the `DRILL_SORTS` whitelist.
  - Unknown keys fall back to `consulted_at`; `dir` is asc, otherwise desc.
  - `consultation_id desc` is always added as a tie-break.
- **Modes** (`resolve()`):

  | Request | Rows returned |
  |---|---|
  | `metric=today` | today's consultations, all of them |
  | `day=YYYY-MM-DD` (regex-checked) | that single day |
  | neither | the dashboard window, cases only |
- **Export:**
  - Pages through results in chunks of 500 by mutating `$request->query('page')`, up to `EXPORT_LIMIT=50000`, collecting everything in memory before `streamDownload`.
  - Output: CSV named `outbreak-analytics-Ymd-His.csv`.
  - Formula injection guard: cells starting with `= + - @ \t \r` are prefixed with `'`.
  - Truncation at 50,000 rows is **silent**.
  - No rate limit on the route.

**D. PHI, reveal and audit**
- **Masking:** patient IDs are stored masked (`PatientIdMasker::mask`: first 4 characters + `*` + last 2). `fullPatientIds()` reads the full IDs from `student_appointments` only when a reveal is requested.
- **Reveal:**
  - Allowed only for `PatientIdMasker::REVEAL_ROLES = [director, super_admin]`. This is a **role** check, not an RBAC permission, so per-staff overrides cannot change it.
  - `reveal=1` without one of those roles returns 403.
- **Open record:**
  - Requires `canReveal` plus a clinical permission.
  - `record()` logs `id_revealed`, then redirects to `clinical.triage.index?student_number={student_number ?? employee_number}`.
- **Audit log:** `AnalyticsAuditLogger` → `analytics_audit_logs` (user_id, role, action, filters JSON, row_count, IP).
  - Actions: `drill_through_opened`, `csv_exported`, `id_revealed`.
  - No UI exists to view the log.
- **Verified audit gap:** `index()` logs `drill_through_opened` only when `page ≤ 1 && !sort && !reveal` (`AnalyticsDrillThroughController.php:48`). `DrillThroughModal.vue` always sends `sort=consulted_at` (L72-81, L119), and so do `DrillThrough.vue` `go()`/`sortBy()`. Opening a drill-through from the dashboard is therefore **never** logged as opened. Reveals and exports are still logged.

**F. Observations**
- The page and the modal duplicate the row/column definitions and colour logic.
- Removing the "day" chip on the page also drops `reveal`.

#### 3.7.3 Reports Center (`/reports`) and the 9 reports
**A. Identification**
- All reports are `GET` routes under `auth` + `permission:reports`, handled by `ReportController`.
- `ReportRegistry::find($key)` maps a key to its `App\Services\Reports\Definitions\*` class (404 if unknown). Each definition implements `ReportDefinition` (`key`, `title`, `usesDateRange`, `columns`, `rows`).
- **`columns()`, `title()` and `usesDateRange()` have no callers.** Every Vue page re-declares its own columns, and the `total: true` column flag is never rendered.

| Report | Vue page | Definition | Date range | Report-specific filters |
|---|---|---|---|---|
| Reports Center | `ReportsIndex.vue` | — | — | category + client-side search over `reportsCatalog.ts` |
| Disease Trend | `DiseaseTrendReport.vue` | `DiseaseTrend` | ✔ | — |
| Outbreak Monitoring | `OutbreakMonitoringReport.vue` | `OutbreakMonitoring` | ✔ | — |
| Patient Demographics | `PatientDemographicsReport.vue` | `PatientDemographics` | ✔ | — |
| Foot Traffic | `FootTrafficReport.vue` | `FootTraffic` | ✔ | — |
| Provider Utilization | `ProviderUtilizationReport.vue` | `ProviderUtilization` | ✔ | — |
| Dispensation Summary ⚠️ | `DispensationSummaryReport.vue` | `DispensationSummary` | ✔ | category |
| Inventory Status ⚠️ | `InventoryStatusReport.vue` | `InventoryStatus` | snapshot | category, stock_status |
| Expiring Medicines ⚠️ | `ExpiringMedicinesReport.vue` | `ExpiringMedicines` | snapshot | category, months_window |
| APE Compliance ⚠️ | `ApeComplianceReport.vue` | `ApeCompliance` | academic year | academic_year, college, compliance_status |

⚠️ = uncommitted changes. These diffs, and the one in `ReportFilterBar.vue`, only add label/id associations. `ReportFilterBar` uses `useId()`; the four pages use static ids.

**B. Shared UI**
- **`Components/Reports/ReportFilterBar.vue`:**
  - `ReportSwitcher`: a dropdown with search for jumping between reports.
  - Date-mode toggle:
    - Academic mode: School Year → Semester → Grading Period.
    - Calendar mode: Daily / Weekly / Monthly / Custom.
  - A `#filters` slot for report-specific filters.
  - Clinic Branch select.
  - **Run Report** button with an inline error.
  - A **disabled** "Export…" select (title "Export is coming soon").
  - **Print** button (`window.print()`).
- **`ReportCanvas.vue`:**
  - Printable sheet with the header "ACMS Adamson University Clinic Management System", title and timeframe.
  - "Generated on" is computed once at setup, so it goes stale after Run Report because of `preserveState`.
  - Signature block: "Prepared by" (current user) and "Noted by Clinic Director".
  - Print CSS hides `.no-print`.
- **`DataTable.vue`:** a plain table. No sorting, no pagination, no totals row. Rows are keyed by index. Default empty text is "No data available for the selected range."
- **`ReportsIndex`:**
  - Static catalogue table.
  - "Last Visited" comes from `localStorage.reportLastVisited`. It is only stamped when a report is opened from the index; `ReportSwitcher` navigation does not update it.

**C. Shared implementation**
- **Running a report:**
  - Nothing runs until the user clicks Run Report.
  - Run Report calls `router.get(route, payload, {preserveState, preserveScroll, only:['rows','filters']})`, and the query lands in the URL.
  - On reload, `initial` restores the date mode and range by matching a term or period on its first 10 characters; otherwise it falls back to Custom.
  - Inventory, Expiring and APE do **not** pass `:initial`. On a fresh load with `?clinic_id=`, the branch select shows "All Branches" while the data is filtered.
- **Validation** (`ReportController::validated`):

  | Parameter | Rule |
  |---|---|
  | `start_date` | nullable date |
  | `end_date` | nullable date, `after_or_equal:start_date` |
  | `clinic_id` | integer, `exists:clinics` |
  | `category` | free string |
  | `stock_status` | `all`, `in_stock` or `out_of_stock` |
  | `months_window` | 3, 6 or 12 |
  | `academic_year` | free string |
  | `college` | free string |
  | `compliance_status` | `pending` or `cleared` |

  Validation errors go through the standard redirect-with-errors, and **no page displays them**.
- **Date range** (`App\Support\Reports\ReportRange::fromInput`):
  - Both dates are required, otherwise the range is null and date-based definitions return no rows. **Every date-based report therefore opens empty.**
  - Whole days in the app timezone. There is **no maximum range**.
- **Calendar presets** (`ReportFilterBar.resolveCalendarRange`) use the browser's local date:
  - Daily = today.
  - **Weekly = today−7 to today, which is 8 days.**
  - Monthly = the 1st of the month to today.
- **Clinic scoping** (`ReportController::effectiveClinicId`):
  - super_admin and global staff can choose any clinic or all clinics.
  - Branch staff are forced to their own `clinic_id`.
  - The frontend `canPickClinic` checks only `auth.staff.clinic_branch == null`, so a super_admin who has a branch never sees the selector even though the server allows it.
- **Export:** none (disabled placeholder). **Pagination and sorting:** none; every row is built in PHP.

**D. Per-report rules**
1. **Disease Trend:** `AnalyticsQueryService::symptomTotals(casesOnly:false)` on the analytics tables.
   - Counts every symptom row, including untracked symptoms, follow-ups and repeat visits, from completed non-dental consultations only.
   - The page includes a note explaining why its numbers differ from the dashboard.
   - The `provenance` prop is sent but never rendered.
2. **Outbreak Monitoring:** same totals as Disease Trend.
   - Each symptom's status is the worst of its `clusters()` statuses: Outbreak > Warning > Dismissed > Below threshold.
   - Symptoms with no cluster show "Not tracked", even when they are tracked but had no cases. This label is misleading.
3. **Patient Demographics:** reads **live** `student_appointments` through `StudentAppointment::scopeInReportRange`.
   - Date precedence is `scheduled_at → appointment_date → created_at`, the reverse of analytics.
   - Includes all statuses and dental appointments.
   - Groups by college or department, otherwise "Unknown".
   - Uses the `reportBucket` rule: an approved appointment more than 30 min past its slot counts as missed.
4. **Inventory Status:** a snapshot.
   - Admin/global users who pick a clinic get that clinic's items plus shared items.
   - `stock_status=in_stock` includes low_stock and critical items.
5. **Dispensation Summary:** reads `DispensingRecord` rows by `created_at`.
   - Decrypts `dispensed_items` and counts records that fail to decrypt; these surface as a `warnings` prop shown in `AlertBanner`.
   - **Bug:** Run Report reloads `only:['rows','filters']`, so `warnings` is never refreshed.
6. **Expiring Medicines:** `InventoryBatch` rows with `expiry_date ≤ now + N months` and `quantity_remaining > 0`.
   - Already-expired batches are included with status "expired".
   - `$batch->item->name` is read without a null check. A batch whose item is soft-deleted is a potential **500** (inferred, NOT VERIFIED).
7. **Foot Traffic:** live appointments grouped by `reportDate()`.
   - Columns: total, completed, cancelled, missed, rejected, other. Newest first. Includes dental.
8. **APE Compliance:** no date or clinic scope; the filter bar hides both.
   - Population: student assistants UNION ALL every employee, with no `is_active` filter.
   - Year defaults to `AcademicYear::current()`.
   - `pending` means "not cleared", which includes `not_started`.
   - The College filter matches college or department names exactly.
   - Shows **full names** to every `reports` holder, which includes dentists and physicians by default.
   - The controller sends `->unique()->sort()` collections without reindexing, so they may serialise as JSON objects (NOT VERIFIED).
9. **Provider Utilization:** rows are per clinic × service (Physician/Dentist), **not** per provider. The page carries an amber caveat saying so.
   - **Verified bug:** the Physician branch uses `whereNotIn('appointment_type', $dental)` (`ProviderUtilization.php:65`). SQL excludes NULL `appointment_type` from that comparison, so those rows are dropped. The analytics code handles NULL explicitly.

**F. Cross-report consistency**
- All 9 use `ReportCanvas`, `ReportFilterBar`, `DataTable` and `only:['rows','filters']`.
- Date-range reports share `:initial`, `formatReportRange` (`composables/useReportFormat.ts`) and the `canPickClinic` gate.
- Snapshot reports use `hide-date-filters` and do not pass `:initial`.
- APE Compliance is the outlier:
  - Its `runReport()` ignores the payload.
  - Its props are snake_case (`academic_years`), while the others use camelCase (`academicTerms`).
  - Its timeframe is static.
- `AcademicTerm` and `AcademicPeriod` TS interfaces are re-declared in three pages. FootTraffic, Provider and Dispensation use `periods: any[]`.
- Report titles are duplicated in four places: PHP `title()`, `reportsCatalog.ts`, `<Head>`, and the `ReportCanvas` title.
- Analytics-backed reports and live-table reports use different date-precedence and inclusion rules, so their counts are not directly comparable.

**Tests present (not run):**
- Feature: `AnalyticsDashboardTest`, `AnalyticsRefreshTest`, `OutbreakAnalyticsTest`, `OutbreakDetectionServiceTest`, `OutbreakSymptomEligibilityTest`, `tests/Feature/Reports/{ClinicScopeTest,DispensationSummaryTest,FootTrafficTest}`.
- Vitest: `chartOptions.test.ts`, `EpidemicLineChart.test.ts`, `SymptomClustersCard.test.ts`, `AttackRateAlertDetail.test.ts`, `useAnalyticsFilters.test.ts`.

---

## 4. Component and Implementation Inventory

### 4.1 Shared UI components (`resources/js/Components`) and their consumers
Consumers were found by grepping imports across Pages, Components and Layouts.

| Component | Implementation | Used by |
|---|---|---|
| `Modal.vue` | Native `<dialog>` + `showModal()`. Escape/backdrop emit `close` when `closeable`. Locks body scroll. `maxWidth` sm–4xl. | ConfirmDialog, AddSymptomModal, AnalyticsDetailModal, ApeDetailModal, ApeFilePreviewModal, ClinicBranchesSection, CsvImportModal, DeleteUserForm, ItemsRecord (4 modals), ManagePatientModal, ManageStaffModal, PatientHistoryRecordModal |
| `ConfirmDialog.vue` ⚠️ | The app's only confirmation dialog. Props: `tone` (danger/warning/primary/success/neutral; legacy `danger`), `icon`, `processing` (disables both buttons and blocks Escape/backdrop), `noteLabel` + `v-model:note`, `error`, default slot. Danger/warning focus Cancel. Has a Vitest suite. | 24 consumers: every module except Reports |
| `Pagination.vue` | Renders Laravel paginator `links` as Inertia `<Link preserve-scroll preserve-state>`; "Showing x–y of z"; `aria-current`; hidden when `lastPage ≤ 1`. | **Only** `PatientManagement/Index`, `ApeCompliance/Index`, `DrillThrough` |
| `EmptyState.vue` | `<p>` with slot | **No importers** (dead). Every page writes its own empty text. |
| `TextareaInput.vue` | — | **No importers** (dead) |
| `AppointmentDetailModal.vue` | Imports `useClinicalTriage` | **No importers** (dead) |
| `SelectInput.vue` | Styled `<select>` | Only `StudentAppointments/History`. Every other page uses native `<select>` with inline classes. |
| `TextInput.vue` | `v-model` input exposing `focus()` | 23 consumers (forms across auth, management, inventory) |
| `StatusBadge.vue` + `statusTones.ts` | Pill coloured by a tone map | Inventory Dashboard, ItemsRecord, History, Home, Notifications, SchedulingScaffold, APE Index, analytics cards |
| `Dropdown.vue` | Breeze dropdown | PatientManagement filter panel, ClinicTrafficStatusCard |
| `LayoutTeleport.vue` | Teleports the page title into the layout top bar | ~23 staff pages |
| `PortalPageTitle.vue` | Title for patient pages | 6 patient pages |
| `CsvImportPanel.vue` / `CsvImportModal.vue` | `useForm({file})` + `forceFormData`; template link; result list | ItemsRecord, PatientRegistration. Not used by PopulationMasterlistSection, which has its own file input. |
| `Analytics/FilterMultiSelect.vue` | Searchable checkbox list with keyboard support; emits on every toggle | AnalyticsFilterBar, Clinical/AddSymptomModal |
| `Reports/{ReportCanvas, ReportFilterBar, DataTable, ReportSwitcher}` | §3.7.3 | All 9 report pages |
| `WeeklyCalendarGrid` / `MonthCalendar` | Two separate calendar implementations | ClinicMasterSchedule / ProviderSchedule. The patient booking page has a **third**, inline calendar. |
| `Clinical/PatientSearchBar` | ARIA combobox | ClinicalTriage, Odontogram |
| `CollegeSelect`, `DepartmentSelect`, `StudentRoleFields`, `PatientProfileFields` | Shared profile field groups | PatientRegistration, ManagePatientModal, ActivateAccount, CompleteProfile, PatientManagement Index (filters) |
| `ToastContainer` / `Toast` + `useToast` | Global module-scoped queue | Mounted once in `app.ts`. Called by ClinicBranchesSection, ClinicMasterSchedule, ClinicTrafficStatusCard, StaffManagement Create/Index, History, ManagePatientModal, ManageStaffModal, OutbreakSymptomEligibilitySection, SchedulingScaffold, SymptomManagementSection. **Not** used by Inventory, Clinical, Auth or Reports pages. |
| `AlertBanner` | Warning banner | Only DispensationSummaryReport |

### 4.2 Composables (`resources/js/composables`)

| Composable | Purpose / technique | Consumers |
|---|---|---|
| `useToast` | Global toast queue (4 s default) | see above |
| `useAnalyticsFilters` | Filter state ⇄ URL (`key[]=`), `router.get` with preserveState/Scroll, no `only` | Dashboard, DrillThrough and all analytics cards |
| `useOutbreakReview` | `fetch` POST/DELETE with CSRF meta header | SymptomClustersCard, ActiveOutbreaksDetail |
| `useReportFormat` | `formatReportRange` | 6 date-range reports (not Inventory/Expiring/APE) |
| `useClinicApi` | `fetch` wrappers for schedule/availability; contains dead functions (§3.3.4) | ClinicMasterSchedule, SchedulingScaffold |
| `useProviderSchedule` | 30 s poll, AbortController | ProviderSchedule |
| `useClinicalTriage` | Triage state; consultation/dispense/quick-register `fetch`; inventory search 300 ms | ClinicalTriage (+ dead AppointmentDetailModal) |
| `usePatientSuggestions` | Typeahead, 300 ms debounce, AbortController | useClinicalTriage, useOdontogram |
| `usePatientHistory` | History fetch | ClinicalTriage, Odontogram |
| `useOdontogram` | Chart state, Pasta rule, save | Odontogram, OdontogramChart, DentalHistoryDetail |
| `useSymptomCatalog` | 250 ms debounce, AbortController | SymptomSelector |
| `useApeCompliance` | `fetch` + **axios** (the only axios user in the app) multipart upload with progress/abort | APE staff and patient pages |
| `useApeFeedback` | Per-card inline feedback, 6 s | APE pages |
| `usePatientNavigation` / `usePatientLinks` | Single patient sidebar definition | 6 patient pages |
| `usePatientProfileForm` | Shared profile `useForm` | ActivateAccount, CompleteProfile, ManagePatientModal, PatientProfileFields |
| `useUnreadIndicator` | Unread dot/pulse | ClinicPortalLayout |
| `useInView` | IntersectionObserver + reduced motion | Landing HeroCarousel, AboutSection |

### 4.3 Data-transport techniques in use

| Technique | Where |
|---|---|
| Inertia props (server-rendered) | Every page |
| Inertia `router.get` with `preserveState` (+`only`) | PatientManagement, APE Index, Reports (Run Report), ClinicMasterSchedule (branch switch), Dashboard filters |
| Inertia `useForm` | Auth/PatientAuth forms, Profile, Patient Account, Staff/Patient management, System Settings, Inventory forms, PatientRegistration, CSV panels, Booking, History/Notifications actions |
| Inertia `router.patch/delete/reload` | Staff active toggle, academic term activate, ClinicBranches, ItemsRecord delete, DistributeStocks confirm, booking cancel reload, cluster review reload |
| Native `fetch` (JSON) | Triage/Odontogram (search, history, save), ClinicMasterSchedule (snapshot, approve/reject/reschedule, availability), ProviderSchedule, Patient Home traffic poll, SymptomManagement, OutbreakEligibility, ConsultationsTodayDetail, DrillThroughModal, ItemsRecord/Distribute batch fetch |
| axios | `useApeCompliance` uploads only (`resources/js/bootstrap.ts` configures axios globally) |
| Polling | Master Schedule snapshot 20 s + traffic 15 s; Patient Home traffic 15 s; Booking availability 15 s; ProviderSchedule 30 s |

---

## 5. Constraints and Business Rules (consolidated)

Detailed rules live in each module section. This section indexes the most consequential ones by enforcement layer.

### 5.1 Authorization layer
- **Staff:** route middleware `permission:` (any-of) is the primary gate. Policies exist but most return `true`:
  - `StudentAppointmentPolicy::manage`
  - `DentalRecordPolicy::manage`
  - `DispensingRecordPolicy::manage`
  - `PatientMedicalInfoPolicy::manage`

  Clinical controllers never call them.
- **Role checks that bypass RBAC overrides:**
  - Drill-through ID reveal (`PatientIdMasker::REVEAL_ROLES`)
  - APE add-test (`authorizeTestManagement`)
  - Staff password reset (`canResetPasswordOf`)
  - Staff-management sensitive-change rules
- **Branch scoping:**
  - `ClinicScope` applies to InventoryItem, InventoryTransaction and DispensingRecord.
  - The inventory `forBranch` scope applies to inventory queries.
  - `ReportController::effectiveClinicId` scopes reports.
  - Master-schedule views use `resolveBranchContext`.
  - **Scheduling mutations (approve/reject/reschedule/status/destroyAvailability) are not branch-checked.**
- **Patients:**
  - Ownership checks via `StudentAppointmentPolicy` view/cancel/respondToOffer, `notifications()` relation scoping, and APE `ownsRequiredTest`.
  - APE ownership is not year-bounded.
- **Throttles:**
  - Login: 5 attempts per key.
  - Patient booking, code, contact and activation-link routes: `throttle:6,1` variants.
  - Plain `throttle:6,1` routes share one per-IP bucket for guests.

### 5.2 Status machines

| Entity | States | Enforced where | Gaps |
|---|---|---|---|
| StudentAppointment | pending → approved / rejected / rescheduled(offer) → approved / cancelled; approved → missed (cron) / completed (consultation or status endpoint) | `ClinicMasterScheduleApiController`, `StudentAppointmentController`, jobs | `updateStatus` allows any → approved/completed/missed; patient cancel allows any → cancelled; pending never expires (§3.3) |
| InventoryTransfer | pending → received | `InventoryController@confirmTransfer` | No cancel path; double-confirm race (§3.6.4) |
| ApeRecord | pending → cleared | `ApeComplianceController@clear` | `incomplete` never set; clearance never revoked (§3.5.8) |
| ClinicStaff | active ⇄ inactive | `StaffManagementController` with last-admin protection | — |
| Student/Employee | active ⇄ deactivated; pending activation (`must_change_password`) → active | PatientManagement, ActivateAccount | Deactivation does not block login |
| OutbreakReview | (none) → confirmed / dismissed → deleted (undo) | `OutbreakReviewController` | Hard delete; no server-side episode check |
| Symptom | active ⇄ inactive; analytics eligibility unreviewed → eligible/excluded | SymptomManagement, OutbreakSymptomEligibility | Eligibility cannot return to unreviewed |

### 5.3 Date and time rules
- App timezone: `Asia/Manila`.
- Booking:
  - Mon–Fri only.
  - Slots 09:00 / 11:00 / 13:00 / 15:00 (`config('clinic.slots')`, duplicated in 4 frontend places).
  - Must be after now and within 56 days.
  - Requires an explicit availability row (closed by default).
- Reschedule offer expires at `min(now+3d, proposed time)`.
- Auto-missed at slot time + 30 min (5-minute cron).
- Reminders cover tomorrow's approved appointments (hourly).
- Patient reset codes: 10-minute TTL, 5 attempts, 60 s cooldown. The 15-minute verification window is not enforced.
- Activation links last 7 days.
- Reports: whole days, no maximum range. The "Weekly" preset covers 8 days.
- Analytics: 3/7/14/30-day windows, no lower bound on `shift`.
- Frontend date defaults sometimes use UTC (`toISOString().slice(0,10)`) in inventory forms and `useClinicApi.toggleAvailability`.

### 5.4 Database-level constraints worth knowing before changing a page
- `student_appointments`: partial unique `(COALESCE(clinic_branch,''), scheduled_at)` for active statuses, and `(student_number, appointment_type, type_semester)`. The latter does not cover employees.
- `inventory_items`: unique `(item_code, clinic_id)`. NULLs are distinct on Postgres, and trashed rows still count.
- No unique index on `clinic_availabilities (date, clinic_branch)`, `students/employees.email_hash`, or `academic_terms`.
- Unique: `ape_records (patient, academic_year)`, `ape_required_tests (record, test_type)`, `ape_documents.ape_required_test_id`, `symptoms.normalized_name`, `masterlist_aliases (alias_name, unit_type)`, `outbreak_reviews` key, `clinic_staff_permissions (staff, key)`, `clinic_traffic_statuses.clinic_id`, `clinics.name`, `settings.key`.
- Encrypted columns (cast `encrypted` / `encrypted:array`):
  - emails (`EmailCast` + `email_hash`)
  - appointment `reason`, `rejection_note` and clinical fields
  - `dispensed_items`, `notes`
  - `dental_records.chart`
  - `ape_records.remarks`
  - APE files (encrypted on disk)

  Encrypted columns cannot be searched with `LIKE`. That is why email search is exact-hash only.
- Unmapped DB errors surface as the generic "Something went wrong" 500 (`bootstrap/app.php`).

---

## 6. Data and Dependency Mapping

### 6.1 Page → controller → primary models/tables

| Page | Controller(s) | Models / tables | Services / support |
|---|---|---|---|
| Dashboard | ClinicStaffDashboardController, OutbreakReviewController | `analytics_*` star schema, OutbreakReview, Setting, ClinicStaff | AnalyticsQueryService, AnalyticsFilters, OutbreakThreshold, OutbreakAnalyticsService |
| DrillThrough | AnalyticsDrillThroughController | `analytics_*`, StudentAppointment, AnalyticsAuditLog | AnalyticsQueryService, AnalyticsAuditLogger, PatientIdMasker |
| Reports (×9) | ReportController | analytics tables, StudentAppointment, InventoryItem/Batch, DispensingRecord, ApeRecord, Student, Employee | ReportRegistry, Definitions/*, ReportRange |
| Clinical Triage | ClinicalTriageController, SymptomController, PatientRegistrationController@quickRegister | Student, Employee, PatientMedicalInfo, StudentAppointment, DispensingRecord, DentalRecord, InventoryItem/Batch, Symptom, BodyRegion | InventoryStockService, SymptomCatalogService |
| Odontogram | OdontogramController (+ triage lookups) | DentalRecord, StudentAppointment | — |
| Patient Registration | PatientRegistrationController, CsvTemplateController | Student, Employee, PatientMedicalInfo, College, Department | CsvImportService, ActivationInvite, EmailHash |
| Master Schedule | ClinicStaffClinicMasterScheduleController, ClinicMasterScheduleApiController, ClinicTrafficStatusController | StudentAppointment, ClinicAvailability, ClinicTrafficStatus, Clinic | ClinicScheduleSnapshot, ClinicTrafficStatusSnapshot, NotifySlotClosureCancellationsJob |
| Provider Schedule | ProviderScheduleController, ClinicMasterScheduleApiController@updateStatus | StudentAppointment | — |
| Inventory (×4) | InventoryController, CsvTemplateController | InventoryItem, InventoryBatch, InventoryTransaction, InventoryTransfer, Clinic | InventoryStockService, CsvImportService |
| APE (staff/patient) | ClinicStaff\ApeComplianceController, Patient\ApeComplianceController | ApeRecord, ApeRequiredTest, ApeDocument, Student, Employee | ApeRecordProvisioner, ApeDocumentUploader, ApeDocumentStorage, AcademicYear |
| Patient Management | PatientManagementController | Student, Employee, College, Department | PatientProfileSetup, ActivationInvite |
| Staff Management | StaffManagementController | User, ClinicStaff, ClinicStaffPermission | PermissionResolver, EmailHash |
| System Settings (+4 sections) | SystemSettingsController, ClinicManagementController, SymptomManagementController, OutbreakSymptomEligibilityController, MasterlistController | Setting, AcademicTerm/Period, Clinic, Symptom, BodyRegion, `analytics_dim_symptom`, Department, College, MasterlistAlias | SymptomCatalogService, MasterlistImportService, AnalyticsRefreshService |
| Booking/History/Notifications | StudentAppointmentController | StudentAppointment, Clinic, ClinicAvailability, `notifications` | ResolvesPatient |
| Patient Home / Account | PatientHomeController, PatientAccountController | StudentAppointment, DispensingRecord, Clinic, ClinicTrafficStatus, notifications | PatientPasswordResetCodeService |
| Auth pages | Auth\*, PatientAuth\*, ProfileController, ProfileCompletionController | User, ClinicStaff, Student, Employee, `patient_password_reset_codes`, `sessions` | PatientProfileSetup, ActivationInvite |

### 6.2 Jobs, events, observers and notifications
- **Jobs:**
  - `RefreshAnalyticsJob` (30 min)
  - `ProcessOutbreakAnalysisJob` (30 min) → `OutbreakThresholdExceededEvent` → `NotifyClinicAdminsOfOutbreak` (queued; `OutbreakAlertNotification` mail + database)
  - `SendAppointmentRemindersJob` (hourly)
  - `ExpireRescheduleOffersJob` (hourly)
  - `NotifySlotClosureCancellationsJob` (on slot closure)
  - Command `appointments:mark-missed` (5 min)
- **Observer:** `StudentAppointmentAnalyticsObserver` keeps the analytics facts in sync after commit.
- **Notifications:**
  - `AppointmentStatusChangedNotification` (sent with `notifyNow` even though it implements ShouldQueue)
  - `AppointmentReminderNotification`
  - `RescheduleOfferExpiredNotification`
  - `PatientAccountCreatedNotification`
  - `PatientPasswordResetCodeNotification` (ignores opt-out)
  - `OutbreakAlertNotification`

### 6.3 External packages actually used by pages
ApexCharts (dashboard only), Ziggy, Inertia v2, Tailwind forms, Resend (mail transport), S3/flysystem (APE document disk configurable), Redis via predis (cache/queue; deployment-dependent, NOT VERIFIED which driver is active).

### 6.4 Change-impact hot spots (one change affects several pages)
- `ConfirmDialog.vue`: 24 consumers.
- `Modal.vue`: 12 consumers.
- `InventoryStockService::distribute`: Clinical dispensing, consultation dispensing, and inventory distribution.
- `StoreStudentAppointmentRequest` / `ClinicAvailability::isSlotBookable`: patient booking only. The staff `slotIsOpen` is a separate copy.
- `ClinicalTriageController` search/suggest/history: Triage **and** Odontogram.
- `AddSymptomModal`: Triage symptom creation **and** System Settings symptom editing.
- `PatientProfileSetup::rules`: ActivateAccount, CompleteProfile, PatientManagement update.
- `CsvImportService`: inventory import, patient import, masterlist preview.
- `ReportFilterBar`/`ReportCanvas`/`DataTable`: all 9 reports.
- `HandleInertiaRequests::share`: every page, including the global `staffPendingAppointments` count query.
- `Clinic` names (`clinic_branch` strings) are referenced by staff, appointments, inventory and reports. Renaming a clinic does not cascade.

---

## 7. Cross-Page Comparison

### 7.1 Search implementations

| Page | Where filtering happens | Transport | Debounce | Fields | Case-insensitive / partial | LIKE escaping | Limit / pagination | Resets page | URL-persisted |
|---|---|---|---|---|---|---|---|---|---|
| Patient Management | Server | Inertia `router.get` + `only` | 300 ms | full name, ID, exact email hash | ✔ / ✔ (email exact) | ✔ `ESCAPE '\'` | paginate 12 | ✔ | ✔ |
| APE Compliance (staff) | Server | Inertia `router.get` + `only` | 300 ms | full name, number, department | ✔ / ✔ | ✔ | paginate 15 | ✔ | ✔ |
| Triage / Odontogram patient typeahead | Server | `fetch` JSON | 300 ms + abort | number, first name, last name (separately) | ✔ / ✔ | ✘ | 10 combined (students first) | n/a | ✘ |
| Triage inventory search | Server | `fetch` | 300 ms + abort | name | ✔ / ✔ | ✘ | 10 | n/a | ✘ |
| Symptom selector (triage) | Server | `fetch` | 250 ms + abort | name (+ region) | ✔ / ✔ | ✘ | 50 | n/a | ✘ |
| System Settings › Symptoms | Server + client "needs review" | `fetch` | 250 ms, **no abort** | name (+ region) | ✔ / ✔ | ✘ | 50, silent | n/a | ✘ |
| System Settings › Outbreak eligibility | Server + client | `fetch` | 250 ms | name | ✔ / ✔ | ✘ | 200, silent | n/a | ✘ |
| Inventory Items Record | **Client** | computed | none | name, item_code | ✔ / ✔ | n/a | none (all loaded) | n/a | ✘ |
| Reports Center | **Client** | computed | none | catalogue | — | n/a | static | n/a | ✘ |
| ReportSwitcher | Client | — | — | report titles | — | — | — | — | — |
| Analytics clusters modal | Client | — | — | symptom/unit | — | — | — | — | ✘ |
| FilterMultiSelect | Client | — | — | option labels | — | — | — | — | — |
| Staff Management | **none** | — | — | — | — | — | all rows | — | — |
| Appointment History | none (status filter only, client) | — | — | — | — | — | 100 cap | — | ✘ |

**Same implementation:**
- Patient Management and APE Index share the same pattern (300 ms `setTimeout`, `router.get` with `preserveState/replace/only`, escaped LIKE, `paginate()->withQueryString()`). They are separate copies, not a shared composable.
- Triage and Odontogram share `usePatientSuggestions`.

**Different implementations for similar needs:**
- Inventory items (client) vs patients (server).
- Symptom search in Triage (abort-safe) vs System Settings (no abort).
- Three different debounce intervals (250/300/none).
- Unescaped vs escaped LIKE.

### 7.2 Pagination

| Mechanism | Pages |
|---|---|
| Laravel `paginate()->withQueryString()` + `Pagination.vue` | Patient Management (12), APE Index (15), Drill-through page (25) |
| Laravel paginate rendered inline (no component) | DrillThroughModal |
| Silent hard caps, no pagination | History (100), Notifications (100), symptom search (50), eligibility (200), suggestions (10), inventory history lists (10), dashboards (5–6), triage history (10) |
| Everything loaded at once | Staff list, Inventory items, Reports (all rows), Receive/Distribute item selects |

There are no page-size options anywhere.

### 7.3 Filters

| Page | Filters | Selection | Applied | Persisted |
|---|---|---|---|---|
| Dashboard / Drill-through | window, type, college/office, symptom, branch, source | multi (FilterMultiSelect) | immediately, every toggle | URL |
| Reports | date mode/range, branch, report-specific | single | **on "Run Report"** | URL (partial restore; 3 reports don't pass `:initial`) |
| Patient Management | type, department, college + sort | single | immediately | URL |
| APE Index | tab, status | single | immediately | URL |
| Items Record | category, status | single | immediately (client) | ✘ |
| History | status | single | immediately (client) | ✘ |
| Triage history | All/Dental/General | single | client | ✘ |
| Master Schedule | branch (permission-gated), week | single | immediately | URL (`branch`) |

### 7.4 Forms and submission

| Pattern | Pages | Duplicate-submit guard |
|---|---|---|
| `useForm` + `:disabled="form.processing"` | Most Inertia forms | ✔ |
| `useForm` + ConfirmDialog `processing` | Receive, Distribute, Masterlist, threshold, staff toggle, branch toggle | ✔ |
| `fetch` + local `isSubmitting` | Triage, Odontogram, Master Schedule actions, ProviderSchedule status, symptom edit | ✔ mostly |
| Missing guard | Master Schedule **Approve**; Clinic **delete** dialog; Academic term "Set active"; History/Home cancel/decline dialogs (no `processing`); AddSymptomModal Enter key | ✘ |
| Validation feedback | Inertia `InputError` per field (most); top-of-form error summary (PatientRegistration only); toast (management pages); ConfirmDialog `error` prop (only Distribute transfer receipt) | — |

### 7.5 Modals and dialogs
- The reusable `Modal` (native `<dialog>`) and `ConfirmDialog` are widely adopted.
- Exceptions:
  - The **booking time-slot popup** in SchedulingScaffold is a hand-rolled overlay (no dialog role, Escape or focus trap).
  - The **SymptomClustersCard** inline confirm is a separate in-modal pattern.
  - `AnalyticsDetailModal` wraps `Modal` with its own header and footer.
- No modal warns about unsaved changes.
- `ConfirmDialog`'s `error` prop is used by one dialog only; elsewhere failures go to toasts (which can render behind modals, the stated reason `useApeFeedback` exists) or to field errors hidden behind the dialog.

### 7.6 Loading, error and empty states

| Concern | Approaches found |
|---|---|
| Loading | Inertia progress bar (global); chart skeleton via `router.on('start'/'finish')` (dashboard); spinner overlays (booking calendar, MonthCalendar dimming on every poll); "Fetching…"/"Loading batches…" text; none on reports (relies on progress bar) |
| Errors | Toasts; inline red text; green `status` banners used for failures (auth/patient); silent `catch {}` (ProviderSchedule status, traffic poll, inventory batch fetch); generic 500 page for DB errors |
| Empty | Hand-written `<p>`/`<tr>` per page; `DataTable` default text; `EmptyState.vue` exists but is unused; drill-through has a rich empty state with provenance |

### 7.7 Calendars and date pickers
- Three independent calendars: `WeeklyCalendarGrid` (staff week), `MonthCalendar` (provider month, 42 cells), and the inline month grid in `SchedulingScaffold` (patient, Mon–Fri).
- Date pickers are native `<input type="date">` everywhere. Date parsing differs: wall-clock string stripping vs `new Date(iso)`.

---

## 8. UI/UX Consistency Findings

1. **Layout/navigation:**
   - Staff pages have no Profile link.
   - `/profile` swaps to a 3-item sidebar.
   - The patient portal has a consistent single nav definition (`usePatientNavigation`).
   - The staff sidebar promotes child items when the parent permission is missing.
2. **Feedback:**
   - Server flash is not shared globally. Some pages pass `status` explicitly; inventory pages show nothing on success.
   - Failures share the green `status` styling.
   - Toasts are used in about 11 places and absent in Clinical, Inventory, Auth and Reports.
3. **Native vs component controls:**
   - `SelectInput` is used once; elsewhere native `<select>` with copied Tailwind classes.
   - `EmptyState`/`TextareaInput` are unused.
   - Icon-only buttons lack `aria-label` (ItemsRecord row actions, MonthCalendar nav, booking month nav, symptom chip ×).
4. **Keyboard access gaps:**
   - Clickable `<div>`/`<tr>` rows: PastRecordCard, APE table rows, Master Schedule grid cells.
   - Mouse-only selection: odontogram surfaces, inventory and symptom dropdowns.
   - The booking popup has no focus management.
5. **Form accessibility:**
   - `InputError` is not linked via `aria-describedby`/`aria-invalid` anywhere.
   - The uncommitted working-tree changes add label/id wiring to about 15 files; others (SymptomManagementSection, StudentRoleFields detail inputs) still lack it.
6. **Copy inaccuracies:**
   - "student" used where the patient may be an employee.
   - "Clinic Clinic" header on Provider Schedule.
   - Attack-rate population text contradicts the ranking logic.
   - "Pending / Incomplete" includes not-started.
   - The reminder email offers a cancel the UI doesn't provide.
   - "Critical / Low" card excludes low stock.
7. **Responsive behaviour:**
   - Sidebar becomes a drawer below `lg`.
   - History filter switches select ↔ pills at `sm`.
   - Pagination hides middle links below `sm`.
   - Privacy TOC hidden below `lg`.
   - Odontogram requires 1200 px horizontal scroll.
   - Report tables have no responsive treatment beyond overflow (NOT VERIFIED visually).
8. **Time handling:** browser-timezone computations on patient booking/home vs Asia/Manila on the server, plus UTC `toISOString` dates in inventory forms.

---

## 9. Technical Debt and Standardization Opportunities
Observations only. This audit does not prescribe redesigns.

**Correctness defects (confirmed in source)**

| Defect | Location | Section |
|---|---|---|
| Inventory scope-bypass class name missing backslashes | `InventoryController.php:135,369` | §3.6 |
| Dispense success flag reset immediately | `useClinicalTriage.ts:463/479` | §3.4.1 |
| History "Dr." shows the current viewer | `ClinicalTriageController.php:215/287` | §3.4.1 |
| `updateStatus` has no from-state, branch or type check | `ClinicMasterScheduleApiController.php:69-80` | §3.3 |
| Patient cancel works from any status | `StudentAppointmentController.php:189-193` | §3.3 |
| Signed `diffInMinutes` means the reset window is never enforced, and `forget('…*')` clears nothing | §3.1 finding 1 / finding 2 | §3.1 |
| Drill-through open is never audited from the dashboard | `AnalyticsDrillThroughController.php:48` | §3.7.2 |
| Provider Utilization drops NULL types | `ProviderUtilization.php:65` | §3.7.3 |
| Patient login ignores `is_active` | `PatientLoginRequest.php:57` | §3.5.2 |
| Email uniqueness is case-sensitive | `EmailHash`/`PatientProfileSetup` | §3.1 finding 4 |
| Staff login drops the intended URL | `AuthenticatedSessionController.php:33-47` | §3.1 finding 6 |

**Probable defects (inferred, not executed)**
- Inventory transfer double-confirm race.
- Duplicate destination-item INSERT, causing a 500.
- CSV extra-column `array_combine` ValueError, causing a 500.
- Booking `store()` doesn't catch unique violations.
- Expiring Medicines null `item`.
- Dispensation `warnings` not refreshed.
- Masterlist preview lost after alias.
- Duplicate alias causes a 500.
- Stale `appointment_id` reused in Triage/Odontogram.
- Odontogram Cleaning-mode visual state.
- Resend-cooldown error not rendered on VerifyCode.

**Duplicated logic**
- Slot times hard-coded in 4 frontend files plus config.
- Two slot-validity implementations (`isSlotBookable` vs `slotIsOpen`).
- Two outbreak engines (analytics vs legacy `calculateAttackRates`).
- Drill-through columns duplicated in page and modal.
- Report columns/titles duplicated in PHP definitions (unused `columns()`/`title()`), `reportsCatalog.ts` and Vue.
- `AcademicTerm` TS types re-declared in several report pages.
- Server-side search pattern copy-pasted between Patient Management and APE.
- Three calendar components.
- `has(permission)` helper duplicated in `ClinicStaffLayout` and `AuthenticatedLayout`.

**Dead or unused code**
- `/dashboard/epidemic-curve` endpoint.
- `OutbreakDetectionService::detectAnomalies`.
- `useClinicApi` (`updateSlotAvailability`, `toggleAvailability`, `saveSlots`, `saveAvailabilityForDate`).
- `useClinicalTriage.canSubmitForm`.
- `AppointmentDetailModal`, `EmptyState`, `TextareaInput`.
- Academic period routes (no UI).
- `destroyAvailability` (no UI).
- `ApeRecord::STATUS_INCOMPLETE`.
- `rescheduledRequestsLive`.
- `VerifyEmail`/`ConfirmPassword` flows.
- Profile `DeleteUserForm` (403 for all staff).
- `StaffManagement` soft-delete without a route.
- `ReportDefinition::columns()/title()/usesDateRange()`.

**Standardization candidates (observed inconsistencies)**
- Search debounce and abort handling.
- LIKE escaping.
- Server vs client filtering for large lists (inventory, staff).
- Success/error feedback channel (flash vs toast vs inline).
- `ConfirmDialog` `processing`/`error` usage.
- `fetch` error handling (`response.ok` checks).
- Date parsing helpers.
- Native `<select>` vs `SelectInput`.
- Empty-state component.
- Clinic identification by name string vs `clinic_id`.
- Role-based vs permission-based gates.
- Policies that always return true.

**Performance notes**
- Dashboard filter changes recompute every prop (no `only`, non-closure props).
- `staffPendingAppointments` runs a `count()` on every staff request.
- Drill-through export holds up to 50,000 rows in memory.
- Reports and inventory pages materialise all rows.
- ProviderSchedule polls every 30 s and dims the UI each time.

---

## 10. Unverified Areas and Investigation Limitations

### 10.1 Method
- Static reading of source, migrations, config, vendor internals (Carbon, `Arr::forget`, `ThrottleRequests`) and test names.
- **Nothing was executed**: no artisan, PHP, npm, tests, browser or database access.
- Work was split by module across six read-only investigators, plus a cross-cutting pass.
- High-impact claims were re-checked directly against source before inclusion; these are the items described as "verified" in this document.

### 10.2 Items explicitly NOT VERIFIED
- All runtime/visual behaviour, including:
  - dialog/error layering;
  - Inertia state preservation after redirects (ItemsRecord batch cache, CSV modal staying open, booking state);
  - `<select>` revert after a cancelled confirm in ProviderSchedule;
  - 403 handling in Staff Management `onError`.
- Concurrency outcomes (transfer confirm race, reschedule offer race, expiry job vs accept, booking race).
- Whether Laravel event discovery double-registers `NotifyClinicAdminsOfOutbreak`.
- Deployed DB driver specifics (MySQL unique index on `dental_records`; Postgres casts on non-numeric IDs). The deployed queue/cache/session drivers.
- Whether CSV template example college/department rows exist in seed data.
- Whether `academic_years`/`colleges` collections serialise as JSON objects on the APE report.
- Effects of a dual-guard session (staff opening a patient activation link).
- The internals of the `withOutstandingOffer()` scope (relied on, not read line by line).
- The `ApeFilePreviewModal`, `StatusBadge`, `SelectInput` and CSV import component internals were located but only partly read.

### 10.3 Coverage checklist

**Routes:** 174 definitions (165 `web.php` + 9 `auth.php`), all listed in §2.2, plus framework `/up`.

**Vue files under `resources/js/Pages`: 53 total.** All inspected and all documented.

| Kind | Count | Files |
|---|---|---|
| Routable pages | 44 | see the table below |
| Modals / sections / partials | 9 | `PatientManagement/ManagePatientModal`, `StaffManagement/ManageStaffModal`, `SystemSettings/{ClinicBranches,SymptomManagement,OutbreakSymptomEligibility,PopulationMasterlist}Section`, `Profile/Partials/{UpdateProfileInformation,UpdatePassword,DeleteUser}Form` |

Routable pages by module:

| Module | Pages | Documented in |
|---|---|---|
| Public | Welcome, PrivacyPolicy | §3.1.1–3.1.2 |
| Staff auth | Auth/Login, VerifyEmail, ConfirmPassword | §3.1.3–3.1.4 |
| Patient auth | PatientAuth/Login, ForgotPassword, VerifyCode, ResetPassword, Auth/ActivateAccount, Auth/CompleteProfile | §3.1.5–3.1.8 |
| Staff profile | Profile/Edit | §3.1.9 |
| Patient portal | Patient/Home, Patient/Account, Patient/ApeCompliance | §3.2, §3.5.9 |
| Appointments | StudentAppointments/SchedulingScaffold, History, Notifications | §3.3.1–3.3.3 |
| Staff scheduling | ClinicStaff/ClinicMasterSchedule, ProviderSchedule | §3.3.4–3.3.5 |
| Clinical | ClinicStaff/ClinicalTriage, Odontogram, PatientRegistration | §3.4 |
| Administration | ClinicStaff/PatientManagement/Index, StaffManagement/Index, StaffManagement/Create, SystemSettings/Edit, ApeCompliance/Index | §3.5 |
| Inventory | Inventory/Dashboard, ItemsRecord, ReceiveStocks, DistributeStocks | §3.6 |
| Analytics & Reports | ClinicStaff/Dashboard, DrillThrough, Reports/ReportsIndex + 9 report pages | §3.7 |

Counting the student/employee twins and the physician/dentist twins separately gives 52 GET routes that render an Inertia page.

**Not deeply inspected:**
- Landing sub-sections (Audience, Contact, Intro, Privacy, Services, Steps, ValueStrip): checked by grep only.
- `ApeFilePreviewModal`.
- Test bodies, apart from `PatientPasswordResetTest` L255-300.
- Seeders, apart from `InventoryItemSeeder` (grep).
- Blade mail templates.
