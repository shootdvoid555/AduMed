<?php

use App\Http\Controllers\AnalyticsDrillThroughController;
use App\Http\Controllers\ClinicStaff\ApeComplianceController;
use App\Http\Controllers\ClinicStaff\ClinicalTriageController;
use App\Http\Controllers\ClinicStaff\ClinicManagementController;
use App\Http\Controllers\ClinicStaff\ClinicMasterScheduleApiController;
use App\Http\Controllers\ClinicStaff\ClinicTrafficStatusController;
use App\Http\Controllers\ClinicStaff\CsvTemplateController;
use App\Http\Controllers\ClinicStaff\InventoryController;
use App\Http\Controllers\ClinicStaff\MasterlistController;
use App\Http\Controllers\ClinicStaff\OdontogramController;
use App\Http\Controllers\ClinicStaff\OutbreakReviewController;
use App\Http\Controllers\ClinicStaff\OutbreakSymptomEligibilityController;
use App\Http\Controllers\ClinicStaff\PatientManagementController;
use App\Http\Controllers\ClinicStaff\PatientRegistrationController;
use App\Http\Controllers\ClinicStaff\ProviderScheduleController;
use App\Http\Controllers\ClinicStaff\ReportController;
use App\Http\Controllers\ClinicStaff\StaffManagementController;
use App\Http\Controllers\ClinicStaff\SymptomController;
use App\Http\Controllers\ClinicStaff\SymptomManagementController;
use App\Http\Controllers\ClinicStaff\SystemSettingsController;
use App\Http\Controllers\ClinicStaffClinicMasterScheduleController;
use App\Http\Controllers\ClinicStaffDashboardController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\Patient\ApeComplianceController as PatientApeComplianceController;
use App\Http\Controllers\Patient\PatientAccountController;
use App\Http\Controllers\Patient\PatientHomeController;
use App\Http\Controllers\Patient\PrivacyConsentController;
use App\Http\Controllers\PatientAuth\ActivateAccountController;
use App\Http\Controllers\PatientAuth\PatientAuthenticatedSessionController;
use App\Http\Controllers\PatientAuth\PatientForgotPasswordController;
use App\Http\Controllers\PatientAuth\PatientPasswordResetVerificationController;
use App\Http\Controllers\PatientAuth\PatientNewPasswordController;
use App\Http\Controllers\ProfileCompletionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StudentAppointments\StudentAppointmentController;
use App\Support\QueueDrain\QueueBacklog;
use App\Support\QueueDrain\QueueDrainLauncher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
});

Route::get('/privacy-policy', function () {
    return Inertia::render('PrivacyPolicy');
})->name('privacy-policy');

Route::get('/dashboard', ClinicStaffDashboardController::class)
    ->middleware(['auth', 'permission:overview'])
    ->name('dashboard');

Route::get('/dashboard/epidemic-curve', [ClinicStaffDashboardController::class, 'epidemicCurve'])
    ->middleware(['auth', 'permission:overview'])
    ->name('dashboard.epidemic-curve');

Route::get('/dashboard/consultations-today', [ClinicStaffDashboardController::class, 'consultationsTodayBreakdown'])
    ->middleware(['auth', 'permission:overview'])
    ->name('dashboard.consultations-today');

// Confirm or dismiss one episode of a tripped outbreak-detection rule. Same
// roles that can already view the dashboard, since this is part of using it.
Route::middleware(['auth', 'permission:overview'])->prefix('dashboard/outbreak-reviews')->name('dashboard.outbreak-reviews.')->group(function () {
    Route::post('/', [OutbreakReviewController::class, 'store'])->name('store');
    Route::delete('/{outbreak_review}', [OutbreakReviewController::class, 'destroy'])->name('destroy');
});

// Drill-through from the Outbreak Analytics widgets down to the consultations behind a number.
Route::middleware(['auth', 'permission:overview'])->prefix('dashboard/drill-through')->name('dashboard.drill-through.')->group(function () {
    Route::get('/', [AnalyticsDrillThroughController::class, 'index'])->name('index');
    Route::get('/export', [AnalyticsDrillThroughController::class, 'export'])->name('export');
    Route::get('/consultations/{consultation}/record', [AnalyticsDrillThroughController::class, 'record'])
        ->middleware('permission:clinical_triage,consultation_dispensing')
        ->whereNumber('consultation')
        ->name('record');
});

Route::get('/clinic-master-schedule', ClinicStaffClinicMasterScheduleController::class)
    ->middleware(['auth', 'permission:clinic_master_schedule'])
    ->name('clinic.master.schedule');

// Clinical Triage Routes
Route::middleware('auth')->prefix('clinical')->name('clinical.')->group(function () {
    // Nurse loads this page for intake, physician loads it for consultation —
    // either permission is enough to reach the page; the page itself renders
    // the intake vs. consultation/dispense sections based on the viewer's
    // actual permission set.
    Route::get('/triage', [ClinicalTriageController::class, 'index'])
        ->middleware('permission:clinical_triage,consultation_dispensing')
        ->name('triage.index');

    // Physicians search for a patient to consult/dispense to just as nurses
    // search to intake, so either permission should reach these lookups.
    Route::middleware('permission:clinical_triage,consultation_dispensing,odontogram')->group(function () {
        Route::get('/patient/search', [ClinicalTriageController::class, 'searchPatient'])
            ->name('patient.search');

        Route::get('/patient/suggest', [ClinicalTriageController::class, 'suggestPatients'])
            ->name('patient.suggest');
    });

    // Medical history is read by both the intake and consultation sections of
    // the triage page, so either permission grants it.
    Route::get('/patient/{patientId}/history', [ClinicalTriageController::class, 'getMedicalHistory'])
        ->middleware('permission:clinical_triage,consultation_dispensing,odontogram')
        ->name('patient.history');

    Route::middleware('permission:consultation_dispensing')->post('/consultation', [ClinicalTriageController::class, 'storeConsultation'])
        ->name('consultation.store');

    // Symptom catalog — reachable by anyone who can reach triage (intake or
    // consultation side); adding a symptom to the shared catalog is not a
    // broader permission than using the triage page itself.
    Route::middleware('permission:clinical_triage,consultation_dispensing')->group(function () {
        Route::get('/symptoms', [SymptomController::class, 'index'])
            ->name('symptoms.index');

        Route::post('/symptoms', [SymptomController::class, 'store'])
            ->name('symptoms.store');
    });

    Route::middleware('permission:dispensing,consultation_dispensing')->group(function () {
        Route::get('/inventory/search', [ClinicalTriageController::class, 'searchInventory'])
            ->name('inventory.search');

        Route::post('/dispense', [ClinicalTriageController::class, 'dispense'])
            ->name('dispense');
    });

    Route::middleware('permission:register_patient')->group(function () {
        Route::get('/patients/register', [PatientRegistrationController::class, 'create'])
            ->name('patients.register');

        Route::post('/patients', [PatientRegistrationController::class, 'store'])
            ->name('patients.store');

        Route::post('/patients/quick', [PatientRegistrationController::class, 'quickRegister'])
            ->name('patients.quick');

        Route::post('/patients/import/students', [PatientRegistrationController::class, 'importStudents'])
            ->name('patients.import.students');

        Route::post('/patients/import/employees', [PatientRegistrationController::class, 'importEmployees'])
            ->name('patients.import.employees');

        Route::get('/patients/import/students/template', [CsvTemplateController::class, 'students'])
            ->name('patients.import.students.template');

        Route::get('/patients/import/employees/template', [CsvTemplateController::class, 'employees'])
            ->name('patients.import.employees.template');
    });
});

// Odontogram Routes
Route::middleware(['auth', 'permission:odontogram'])->prefix('odontogram')->name('odontogram.')->group(function () {
    Route::post('/record', [OdontogramController::class, 'store'])
        ->name('record.store');
});

// APE Compliance Routes (clinic staff)
Route::middleware(['auth', 'permission:ape_compliance'])->prefix('ape-compliance')->name('ape.compliance.')->group(function () {
    Route::get('/', [ApeComplianceController::class, 'index'])->name('index');
    Route::get('/{patientType}/{patientNumber}', [ApeComplianceController::class, 'show'])->name('show');
    Route::post('/{apeRecord}/required-tests', [ApeComplianceController::class, 'storeRequiredTest'])->name('required-tests.store');
    Route::post('/required-tests/{apeRequiredTest}/document', [ApeComplianceController::class, 'uploadDocument'])->name('required-tests.document.store');
    Route::patch('/required-tests/{apeRequiredTest}/review', [ApeComplianceController::class, 'setReviewed'])->name('required-tests.review');
    Route::patch('/{apeRecord}/remarks', [ApeComplianceController::class, 'updateRemarks'])->name('remarks.update');
    Route::post('/{apeRecord}/clear', [ApeComplianceController::class, 'clear'])->name('clear');
    Route::get('/documents/{apeDocument}/download', [ApeComplianceController::class, 'downloadDocument'])->name('documents.download');
    Route::delete('/documents/{apeDocument}', [ApeComplianceController::class, 'deleteDocument'])->name('documents.destroy');
});

// Inventory Routes
Route::middleware(['auth', 'permission:inventory'])->prefix('inventory')->name('inventory.')->group(function () {
    Route::get('/dashboard', [InventoryController::class, 'dashboard'])
        ->name('dashboard');

    Route::get('/items', [InventoryController::class, 'itemsIndex'])
        ->name('items.index');
    Route::post('/items', [InventoryController::class, 'itemsStore'])
        ->name('items.store');
    Route::patch('/items/{item}', [InventoryController::class, 'itemsUpdate'])
        ->name('items.update');
    Route::delete('/items/{item}', [InventoryController::class, 'itemsDestroy'])
        ->name('items.destroy');
    Route::get('/items/{item}/batches', [InventoryController::class, 'itemBatches'])
        ->name('items.batches');
    Route::get('/items/{item}/history', [InventoryController::class, 'itemHistory'])
        ->name('items.history');
    Route::post('/items/import', [InventoryController::class, 'itemsImport'])
        ->name('items.import');
    Route::get('/items/import/template', [CsvTemplateController::class, 'inventoryItems'])
        ->name('items.import.template');

    Route::get('/receive', [InventoryController::class, 'receiveIndex'])
        ->name('receive.index');
    Route::post('/receive', [InventoryController::class, 'receiveStore'])
        ->name('receive.store');

    Route::get('/distribute', [InventoryController::class, 'distributeIndex'])
        ->name('distribute.index');
    Route::post('/distribute', [InventoryController::class, 'distributeStore'])
        ->name('distribute.store');

    Route::patch('/transfers/{transfer}/confirm', [InventoryController::class, 'confirmTransfer'])
        ->name('transfers.confirm');
});

Route::get('/clinic/schedule/snapshot', [ClinicMasterScheduleApiController::class, 'scheduleSnapshot'])
    ->middleware(['auth', 'permission:clinic_master_schedule'])
    ->name('clinic.schedule.snapshot');

// Polling counterpart to the trafficStatus Inertia prop — gated by the same
// view-or-manage permissions as the prop itself, not clinic_master_schedule,
// so it can never leak data the master-schedule page wouldn't already show.
Route::get('/clinic/traffic-status', [ClinicMasterScheduleApiController::class, 'trafficStatusSnapshot'])
    ->middleware(['auth', 'permission:clinic_traffic_status,clinic_traffic_status_manage'])
    ->name('clinic.traffic-status.show');

// Gated by the dedicated manage tier, not clinic_master_schedule — a staff
// member can see Master Schedule without being able to set a traffic status.
Route::patch('/clinic/traffic-status', [ClinicTrafficStatusController::class, 'update'])
    ->middleware(['auth', 'permission:clinic_traffic_status_manage'])
    ->name('clinic.traffic-status.update');

// Read-only availability lookup: students and employees need this to see open slots when booking.
Route::get('/clinic/availabilities', [ClinicMasterScheduleApiController::class, 'indexAvailabilities'])
    ->middleware('auth:web,student,employee')
    ->name('clinic.availabilities.index');

Route::middleware(['auth:web', 'permission:clinic_master_schedule,physician_schedule,dentist_schedule'])
    ->patch('/clinic/appointments/{studentAppointment}/status', [ClinicMasterScheduleApiController::class, 'updateStatus'])
    ->name('clinic.appointments.status');

// Clinic staff API for schedule management (mutating actions only — staff guard required)
Route::middleware(['auth:web', 'permission:clinic_master_schedule'])->group(function () {
    Route::patch('/clinic/appointments/{studentAppointment}/approve', [ClinicMasterScheduleApiController::class, 'approve'])
        ->name('clinic.appointments.approve');

    Route::patch('/clinic/appointments/{studentAppointment}/reject', [ClinicMasterScheduleApiController::class, 'reject'])
        ->name('clinic.appointments.reject');

    Route::patch('/clinic/appointments/{studentAppointment}/reschedule', [ClinicMasterScheduleApiController::class, 'reschedule'])
        ->name('clinic.appointments.reschedule');

    Route::post('/clinic/availabilities', [ClinicMasterScheduleApiController::class, 'storeAvailability'])
        ->name('clinic.availabilities.store');

    Route::post('/clinic/availabilities/bulk', [ClinicMasterScheduleApiController::class, 'storeAvailabilityBulk'])
        ->name('clinic.availabilities.bulk');

    Route::delete('/clinic/availabilities/{clinicAvailability}', [ClinicMasterScheduleApiController::class, 'destroyAvailability'])
        ->name('clinic.availabilities.destroy');
});

// Physician & Dentist schedule views
Route::middleware(['auth', 'permission:physician_schedule'])->prefix('physician')->name('physician.')->group(function () {
    Route::get('/schedule', [ProviderScheduleController::class, 'index'])
        ->defaults('specialty', 'physician')
        ->name('schedule');
    Route::get('/schedule/appointments', [ProviderScheduleController::class, 'appointments'])
        ->defaults('specialty', 'physician')
        ->name('schedule.appointments');
});

Route::middleware(['auth', 'permission:dentist_schedule'])->prefix('dentist')->name('dentist.')->group(function () {
    Route::get('/schedule', [ProviderScheduleController::class, 'index'])
        ->defaults('specialty', 'dentist')
        ->name('schedule');
    Route::get('/schedule/appointments', [ProviderScheduleController::class, 'appointments'])
        ->defaults('specialty', 'dentist')
        ->name('schedule.appointments');
});

// Every signed-in staff member, whatever they hold; the content itself is
// filtered by effective permissions in HelpCenter.
Route::get('/help', [HelpCenterController::class, 'staff'])
    ->middleware('auth:web')
    ->name('help.index');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/clinic-staff/odontogram', [OdontogramController::class, 'index'])
    ->middleware(['auth', 'permission:odontogram'])
    ->name('clinic-staff.odontogram');

Route::middleware(['auth', 'permission:staff_management'])->prefix('staff')->name('staff.management.')->group(function () {
    Route::get('/', [StaffManagementController::class, 'index'])->name('index');
    Route::get('/create', [StaffManagementController::class, 'create'])->name('create');
    Route::post('/', [StaffManagementController::class, 'store'])->name('store');
    Route::patch('/{clinicStaff}', [StaffManagementController::class, 'update'])->name('update');
    Route::patch('/{clinicStaff}/permissions', [StaffManagementController::class, 'updatePermissions'])->name('permissions.update');
    Route::patch('/{clinicStaff}/password', [StaffManagementController::class, 'resetPassword'])->name('password.reset');
});

Route::middleware(['auth', 'permission:clinic_management'])->prefix('clinics')->name('clinic.management.')->group(function () {
    Route::post('/', [ClinicManagementController::class, 'store'])->name('store');
    Route::patch('/{clinic}', [ClinicManagementController::class, 'update'])->name('update');
    Route::delete('/{clinic}', [ClinicManagementController::class, 'destroy'])->name('destroy');
});

Route::middleware(['auth', 'permission:patient_management'])->prefix('patients')->name('patient.management.')->group(function () {
    Route::get('/', [PatientManagementController::class, 'index'])->name('index');
    Route::patch('/{type}/{id}', [PatientManagementController::class, 'update'])->name('update');
    Route::patch('/{type}/{id}/password', [PatientManagementController::class, 'resetPassword'])->name('password.reset');
    Route::post('/{type}/{id}/activation-link', [PatientManagementController::class, 'sendActivationLink'])
        ->middleware('throttle:6,1')
        ->name('activation-link');
});

Route::middleware(['auth', 'permission:system_settings'])->prefix('system-settings')->name('system.settings.')->group(function () {
    Route::get('/', [SystemSettingsController::class, 'edit'])->name('edit');
    Route::patch('/', [SystemSettingsController::class, 'update'])->name('update');
    Route::post('/academic-terms', [SystemSettingsController::class, 'storeAcademicTerm'])->name('academic-terms.store');
    Route::patch('/academic-terms/{academicTerm}', [SystemSettingsController::class, 'updateAcademicTerm'])->name('academic-terms.update');
    Route::post('/academic-terms/{academicTerm}/periods', [SystemSettingsController::class, 'storeAcademicPeriod'])->name('academic-terms.periods.store');
    Route::delete('/academic-periods/{academicPeriod}', [SystemSettingsController::class, 'destroyAcademicPeriod'])->name('academic-periods.destroy');

    Route::get('/symptoms', [SymptomManagementController::class, 'index'])->name('symptoms.index');
    Route::patch('/symptoms/{symptom}', [SymptomManagementController::class, 'update'])->name('symptoms.update');
    Route::patch('/symptoms/{symptom}/activate', [SymptomManagementController::class, 'activate'])->name('symptoms.activate');
    Route::patch('/symptoms/{symptom}/deactivate', [SymptomManagementController::class, 'deactivate'])->name('symptoms.deactivate');

    // Outbreak eligibility for the analytics symptom dimension — separate
    // from clinical catalog activation above.
    Route::get('/outbreak-symptom-eligibility', [OutbreakSymptomEligibilityController::class, 'index'])
        ->name('outbreak-symptom-eligibility.index');
    Route::patch('/outbreak-symptom-eligibility/{symptomKey}', [OutbreakSymptomEligibilityController::class, 'update'])
        ->name('outbreak-symptom-eligibility.update');

    // Population masterlist: imports an override denominator for attack rate
    // (departments for employees, colleges for students). Preview parses and
    // matches without writing; commit applies the token preview() returned.
    Route::get('/masterlist/template/offices', [CsvTemplateController::class, 'masterlistOffices'])->name('masterlist.template.offices');
    Route::get('/masterlist/template/colleges', [CsvTemplateController::class, 'masterlistColleges'])->name('masterlist.template.colleges');
    Route::post('/masterlist/preview', [MasterlistController::class, 'preview'])->name('masterlist.preview');
    Route::post('/masterlist/commit', [MasterlistController::class, 'commit'])->name('masterlist.commit');
    Route::post('/masterlist/unit', [MasterlistController::class, 'updateUnit'])->name('masterlist.unit.update');
    Route::post('/masterlist/alias', [MasterlistController::class, 'storeAlias'])->name('masterlist.alias.store');
});

Route::middleware(['auth', 'permission:reports'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::get('/disease-trend', [ReportController::class, 'diseaseTrend'])->name('disease-trend');
    Route::get('/outbreak-monitoring', [ReportController::class, 'outbreakMonitoring'])->name('outbreak-monitoring');
    Route::get('/patient-demographics', [ReportController::class, 'patientDemographics'])->name('patient-demographics');
    Route::get('/inventory-status', [ReportController::class, 'inventoryStatus'])->name('inventory-status');
    Route::get('/dispensation-summary', [ReportController::class, 'dispensationSummary'])->name('dispensation-summary');
    Route::get('/expiring-medicines', [ReportController::class, 'expiringMedicines'])->name('expiring-medicines');
    Route::get('/foot-traffic', [ReportController::class, 'footTraffic'])->name('foot-traffic');
    Route::get('/ape-compliance', [ReportController::class, 'apeCompliance'])->name('ape-compliance');
    Route::get('/provider-utilization', [ReportController::class, 'providerUtilization'])->name('provider-utilization');

    Route::get('/{report}/export/{format}', \App\Http\Controllers\ClinicStaff\ReportExportController::class)
        ->whereIn('format', ['pdf', 'xlsx'])
        ->name('export');
});

Route::middleware(['auth', 'permission:audit_log'])->get('/audit-log', \App\Http\Controllers\ClinicStaff\AuditLogController::class)->name('audit.index');

// Unified patient login: one form for both students (9-digit number) and
// employees (10-digit number), routed to the right guard by digit length.
Route::get('/patient/login', [PatientAuthenticatedSessionController::class, 'create'])
    ->middleware('guest:student,employee')
    ->name('patient.login');

Route::post('/patient/login', [PatientAuthenticatedSessionController::class, 'store'])
    ->middleware('guest:student,employee')
    ->name('patient.login.store');

// Account activation from the signed link emailed on registration. `signed`
// is the whole authorization story here — the patient has no password yet —
// so it is paired with a throttle, mirroring verification.verify in auth.php.
Route::get('/patient/activate/{type}/{id}', [ActivateAccountController::class, 'create'])
    ->middleware(['guest:student,employee', 'signed', 'throttle:6,1'])
    ->name('patient.activate');

Route::post('/patient/activate/{type}/{id}', [ActivateAccountController::class, 'store'])
    ->middleware(['guest:student,employee', 'signed', 'throttle:6,1'])
    ->name('patient.activate.store');

Route::post('/patient/logout', [PatientAuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth:student,employee')
    ->name('patient.logout');

// The consent gate for an already-active patient without current-version
// consent. Not gated by privacy.consent itself, or every patient would be
// redirected here in an endless loop.
Route::middleware('auth:student,employee')->group(function () {
    Route::get('/patient/privacy-consent', [PrivacyConsentController::class, 'show'])
        ->name('patient.privacy-consent.show');
    Route::post('/patient/privacy-consent', [PrivacyConsentController::class, 'store'])
        ->name('patient.privacy-consent.store');
});

// Patient password recovery/reset flow (logged out). `web` is included so a
// signed-in clinic staff user is bounced away — this flow is for patients only.
Route::middleware('guest:student,employee,web')->group(function () {
    Route::get('/patient/forgot-password', [PatientForgotPasswordController::class, 'create'])
        ->name('patient.password.request');
    // Code requests get their own bucket (the `patient-code-request` prefix):
    // plain throttle:6,1 keys a guest by IP alone, shared by every route
    // using it, so these would otherwise eat into the verify/reset budget of
    // everyone behind the same campus NAT. The per-patient cooldown in
    // PatientPasswordResetCodeService::issue() is what bounds mail to one
    // inbox; this bounds how fast one client can spray requests.
    Route::post('/patient/forgot-password', [PatientForgotPasswordController::class, 'store'])
        ->middleware('throttle:6,1,patient-code-request')
        ->name('patient.password.email');

    Route::get('/patient/forgot-password/verify', [PatientPasswordResetVerificationController::class, 'create'])
        ->middleware('throttle:6,1')
        ->name('patient.password.verify');
    Route::post('/patient/forgot-password/verify', [PatientPasswordResetVerificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('patient.password.verify.store');
    Route::post('/patient/forgot-password/resend', [PatientPasswordResetVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('patient.password.resend');

    Route::get('/patient/forgot-password/reset', [PatientNewPasswordController::class, 'create'])
        ->middleware('throttle:6,1')
        ->name('patient.password.reset');
    Route::post('/patient/forgot-password/reset', [PatientNewPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('patient.password.reset.store');
});

Route::prefix('student')->group(function () {
    Route::middleware('auth:student')->group(function () {
        Route::get('/profile/complete', [ProfileCompletionController::class, 'edit'])
            ->name('student.profile.complete');
        Route::post('/profile/complete', [ProfileCompletionController::class, 'update'])
            ->name('student.profile.complete.store');
    });

    Route::middleware(['auth:student', 'profile.complete', 'privacy.consent'])->group(function () {
        Route::get('/home', [PatientHomeController::class, 'show'])
            ->name('student.home');
        Route::get('/help', [HelpCenterController::class, 'patient'])
            ->name('student.help');
        Route::get('/clinic-traffic', [PatientHomeController::class, 'trafficStatus'])
            ->name('student.clinic-traffic');

        Route::get('/account', [PatientAccountController::class, 'edit'])
            ->name('student.account.edit');
        // Email changes check the current password here, so cap guesses
        // per account (the throttle keys on the signed-in patient).
        Route::patch('/account', [PatientAccountController::class, 'update'])
            ->middleware('throttle:6,1,patient-contact-update')
            ->name('student.account.update');
        Route::post('/account/password/code', [PatientAccountController::class, 'sendPasswordResetCode'])
            ->middleware('throttle:6,1,patient-code-request')
            ->name('student.account.password.code');
        Route::post('/account/password/code/resend', [PatientAccountController::class, 'resendPasswordResetCode'])
            ->middleware('throttle:6,1,patient-code-request')
            ->name('student.account.password.code.resend');
        Route::post('/account/password/verify', [PatientAccountController::class, 'verifyPasswordResetCode'])
            ->middleware('throttle:6,1,patient-code-verify')
            ->name('student.account.password.verify');
        Route::put('/account/password', [PatientAccountController::class, 'updatePassword'])
            ->name('student.account.password');
        Route::patch('/account/preferences', [PatientAccountController::class, 'updatePreferences'])
            ->name('student.account.preferences');

        Route::get('/appointments', [StudentAppointmentController::class, 'index'])
            ->name('student.appointments.index');
        Route::get('/appointments/history', [StudentAppointmentController::class, 'apiHistory'])
            ->name('student.appointments.history');
        // Keyed on the signed-in patient (auth runs first), so a new IP buys no
        // extra attempts and one patient cannot use up another's.
        Route::post('/appointments', [StudentAppointmentController::class, 'store'])
            ->middleware('throttle:6,1,appointment-booking')
            ->name('student.appointments.store');
        Route::patch('/appointments/{studentAppointment}/cancel', [StudentAppointmentController::class, 'cancel'])
            ->name('student.appointments.cancel');
        Route::patch('/appointments/{studentAppointment}/accept-reschedule', [StudentAppointmentController::class, 'acceptReschedule'])
            ->name('student.appointments.accept-reschedule');
        Route::patch('/appointments/{studentAppointment}/decline-reschedule', [StudentAppointmentController::class, 'declineReschedule'])
            ->name('student.appointments.decline-reschedule');
        Route::get('/appointments/notifications', [StudentAppointmentController::class, 'notifications'])
            ->name('student.appointments.notifications');
        Route::patch('/appointments/{notification}/read-notification', [StudentAppointmentController::class, 'markNotificationRead'])
            ->name('student.appointments.read-notification');
        Route::delete('/appointments/{notification}/notification', [StudentAppointmentController::class, 'deleteNotification'])
            ->name('student.appointments.delete-notification');

        Route::get('/ape-compliance', [PatientApeComplianceController::class, 'index'])
            ->name('student.ape.compliance.index');
        Route::post('/ape-compliance/required-tests/{apeRequiredTest}/document', [PatientApeComplianceController::class, 'uploadDocument'])
            ->name('student.ape.compliance.document.store');
        Route::get('/ape-compliance/documents/{apeDocument}/download', [PatientApeComplianceController::class, 'downloadDocument'])
            ->name('student.ape.compliance.document.download');
        Route::delete('/ape-compliance/documents/{apeDocument}', [PatientApeComplianceController::class, 'deleteDocument'])
            ->name('student.ape.compliance.document.destroy');
    });
});

Route::prefix('employee')->group(function () {
    Route::middleware('auth:employee')->group(function () {
        Route::get('/profile/complete', [ProfileCompletionController::class, 'edit'])
            ->name('employee.profile.complete');
        Route::post('/profile/complete', [ProfileCompletionController::class, 'update'])
            ->name('employee.profile.complete.store');
    });

    Route::middleware(['auth:employee', 'profile.complete', 'privacy.consent'])->group(function () {
        Route::get('/home', [PatientHomeController::class, 'show'])
            ->name('employee.home');
        Route::get('/help', [HelpCenterController::class, 'patient'])
            ->name('employee.help');
        Route::get('/clinic-traffic', [PatientHomeController::class, 'trafficStatus'])
            ->name('employee.clinic-traffic');

        Route::get('/account', [PatientAccountController::class, 'edit'])
            ->name('employee.account.edit');
        // Email changes check the current password here, so cap guesses
        // per account (the throttle keys on the signed-in patient).
        Route::patch('/account', [PatientAccountController::class, 'update'])
            ->middleware('throttle:6,1,patient-contact-update')
            ->name('employee.account.update');
        Route::post('/account/password/code', [PatientAccountController::class, 'sendPasswordResetCode'])
            ->middleware('throttle:6,1,patient-code-request')
            ->name('employee.account.password.code');
        Route::post('/account/password/code/resend', [PatientAccountController::class, 'resendPasswordResetCode'])
            ->middleware('throttle:6,1,patient-code-request')
            ->name('employee.account.password.code.resend');
        Route::post('/account/password/verify', [PatientAccountController::class, 'verifyPasswordResetCode'])
            ->middleware('throttle:6,1,patient-code-verify')
            ->name('employee.account.password.verify');
        Route::put('/account/password', [PatientAccountController::class, 'updatePassword'])
            ->name('employee.account.password');
        Route::patch('/account/preferences', [PatientAccountController::class, 'updatePreferences'])
            ->name('employee.account.preferences');

        Route::get('/appointments', [StudentAppointmentController::class, 'index'])
            ->name('employee.appointments.index');
        Route::get('/appointments/history', [StudentAppointmentController::class, 'apiHistory'])
            ->name('employee.appointments.history');
        // Keyed on the signed-in patient (auth runs first), so a new IP buys no
        // extra attempts and one patient cannot use up another's.
        Route::post('/appointments', [StudentAppointmentController::class, 'store'])
            ->middleware('throttle:6,1,appointment-booking')
            ->name('employee.appointments.store');
        Route::patch('/appointments/{studentAppointment}/cancel', [StudentAppointmentController::class, 'cancel'])
            ->name('employee.appointments.cancel');
        Route::patch('/appointments/{studentAppointment}/accept-reschedule', [StudentAppointmentController::class, 'acceptReschedule'])
            ->name('employee.appointments.accept-reschedule');
        Route::patch('/appointments/{studentAppointment}/decline-reschedule', [StudentAppointmentController::class, 'declineReschedule'])
            ->name('employee.appointments.decline-reschedule');
        Route::get('/appointments/notifications', [StudentAppointmentController::class, 'notifications'])
            ->name('employee.appointments.notifications');
        Route::patch('/appointments/{notification}/read-notification', [StudentAppointmentController::class, 'markNotificationRead'])
            ->name('employee.appointments.read-notification');
        Route::delete('/appointments/{notification}/notification', [StudentAppointmentController::class, 'deleteNotification'])
            ->name('employee.appointments.delete-notification');

        Route::get('/ape-compliance', [PatientApeComplianceController::class, 'index'])
            ->name('employee.ape.compliance.index');
        Route::post('/ape-compliance/required-tests/{apeRequiredTest}/document', [PatientApeComplianceController::class, 'uploadDocument'])
            ->name('employee.ape.compliance.document.store');
        Route::get('/ape-compliance/documents/{apeDocument}/download', [PatientApeComplianceController::class, 'downloadDocument'])
            ->name('employee.ape.compliance.document.download');
        Route::delete('/ape-compliance/documents/{apeDocument}', [PatientApeComplianceController::class, 'deleteDocument'])
            ->name('employee.ape.compliance.document.destroy');
    });
});

// Triggered by an external cron pinger (Render's free plan has no Cron Job
// service) — see .github/workflows/scheduler.yml and CRON_SECRET in
// .env.example. Runs the scheduler, then starts a detached, bounded queue
// drain and returns: the queue is never worked inside this request (a job
// timeout would kill the `artisan serve` process). The response carries
// aggregate backlog figures only, so the workflow log shows a growing queue.
Route::get('/internal/run-scheduled-tasks', function (Request $request, QueueDrainLauncher $drain) {
    $token = config('services.cron.token');

    abort_if(blank($token) || ! hash_equals($token, (string) $request->header('X-Cron-Token')), 403);

    $scheduleExit = Artisan::call('schedule:run');
    $drainStatus = $drain->launch('scheduled-run');
    $backlog = QueueBacklog::snapshot();

    Log::info('Scheduled run triggered.', ['schedule_exit' => $scheduleExit, 'drain' => $drainStatus, ...$backlog]);

    return response()->json(['ok' => true, 'schedule_exit' => $scheduleExit, 'drain' => $drainStatus, ...$backlog]);
})->name('internal.run-scheduled-tasks');

require __DIR__.'/auth.php';
