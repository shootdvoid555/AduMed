<?php

use App\Http\Controllers\ClinicStaff\ClinicalTriageController;
use App\Http\Controllers\ClinicStaff\ClinicMasterScheduleApiController;
use App\Http\Controllers\ClinicStaff\CsvTemplateController;
use App\Http\Controllers\ClinicStaff\InventoryController;
use App\Http\Controllers\ClinicStaff\NotificationTestController;
use App\Http\Controllers\ClinicStaff\OdontogramController;
use App\Http\Controllers\ClinicStaff\PatientRegistrationController;
use App\Http\Controllers\ClinicStaff\ProviderScheduleController;
use App\Http\Controllers\ClinicStaffClinicMasterScheduleController;
use App\Http\Controllers\ClinicStaffDashboardController;
use App\Http\Controllers\Patient\PatientAccountController;
use App\Http\Controllers\Patient\PatientHomeController;
use App\Http\Controllers\PatientAuth\ActivateAccountController;
use App\Http\Controllers\PatientAuth\PatientAuthenticatedSessionController;
use App\Http\Controllers\ProfileCompletionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StudentAppointments\StudentAppointmentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
    ]);
});

Route::get('/dashboard', ClinicStaffDashboardController::class)
    ->middleware(['auth'])
    ->name('dashboard');

Route::get('/clinic-master-schedule', ClinicStaffClinicMasterScheduleController::class)
    ->middleware(['auth'])
    ->name('clinic.master.schedule');

// Clinical Triage Routes
Route::middleware('auth')->prefix('clinical')->name('clinical.')->group(function () {
    Route::get('/triage', [ClinicalTriageController::class, 'index'])
        ->name('triage.index');

    Route::get('/patient/search', [ClinicalTriageController::class, 'searchPatient'])
        ->name('patient.search');

    Route::get('/patient/suggest', [ClinicalTriageController::class, 'suggestPatients'])
        ->name('patient.suggest');

    Route::get('/patient/{patientId}/history', [ClinicalTriageController::class, 'getMedicalHistory'])
        ->name('patient.history');

    Route::post('/consultation', [ClinicalTriageController::class, 'storeConsultation'])
        ->name('consultation.store');

    Route::get('/inventory/search', [ClinicalTriageController::class, 'searchInventory'])
        ->name('inventory.search');

    Route::post('/dispense', [ClinicalTriageController::class, 'dispense'])
        ->name('dispense');

    Route::patch('/appointment/{id}/resolve', [ClinicalTriageController::class, 'resolveFollowUp'])
        ->name('appointment.resolve');

    Route::get('/patients/register', [PatientRegistrationController::class, 'create'])
        ->name('patients.register');

    Route::post('/patients', [PatientRegistrationController::class, 'store'])
        ->name('patients.store');

    Route::post('/patients/quick', [PatientRegistrationController::class, 'quickRegister'])
        ->name('patients.quick');

    Route::get('/patients/import', [PatientRegistrationController::class, 'showImport'])
        ->name('patients.import');

    Route::post('/patients/import/students', [PatientRegistrationController::class, 'importStudents'])
        ->name('patients.import.students');

    Route::post('/patients/import/employees', [PatientRegistrationController::class, 'importEmployees'])
        ->name('patients.import.employees');

    Route::get('/patients/import/students/template', [CsvTemplateController::class, 'students'])
        ->name('patients.import.students.template');

    Route::get('/patients/import/employees/template', [CsvTemplateController::class, 'employees'])
        ->name('patients.import.employees.template');

    // Staff utility: send a sample notification to a chosen address or number
    // to prove email and SMS delivery. Only 'auth' for now, but it exposes the
    // delivery config and spends SMS credits, so it belongs behind the
    // super-admin role once one exists.
    Route::get('/notifications/test', [NotificationTestController::class, 'index'])
        ->name('notifications.test');

    Route::post('/notifications/test', [NotificationTestController::class, 'send'])
        ->name('notifications.test.send');
});

// Odontogram Routes
Route::middleware('auth')->prefix('odontogram')->name('odontogram.')->group(function () {
    Route::get('/patient/{studentNumber}/record', [OdontogramController::class, 'show'])
        ->name('patient.record');

    Route::post('/record', [OdontogramController::class, 'store'])
        ->name('record.store');
});

// Inventory Routes
Route::middleware('auth')->prefix('inventory')->name('inventory.')->group(function () {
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
});

Route::get('/clinic/schedule/snapshot', [ClinicMasterScheduleApiController::class, 'scheduleSnapshot'])
    ->middleware(['auth'])
    ->name('clinic.schedule.snapshot');

// Read-only availability lookup: students and employees need this to see open slots when booking.
Route::get('/clinic/availabilities', [ClinicMasterScheduleApiController::class, 'indexAvailabilities'])
    ->middleware('auth:web,student,employee')
    ->name('clinic.availabilities.index');

// Clinic staff API for schedule management (mutating actions only — staff guard required)
Route::middleware('auth:web')->group(function () {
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
Route::middleware('auth')->group(function () {
    Route::prefix('physician')->name('physician.')->group(function () {
        Route::get('/schedule', [ProviderScheduleController::class, 'index'])
            ->defaults('specialty', 'physician')
            ->name('schedule');
        Route::get('/schedule/appointments', [ProviderScheduleController::class, 'appointments'])
            ->defaults('specialty', 'physician')
            ->name('schedule.appointments');
    });

    Route::prefix('dentist')->name('dentist.')->group(function () {
        Route::get('/schedule', [ProviderScheduleController::class, 'index'])
            ->defaults('specialty', 'dentist')
            ->name('schedule');
        Route::get('/schedule/appointments', [ProviderScheduleController::class, 'appointments'])
            ->defaults('specialty', 'dentist')
            ->name('schedule.appointments');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/clinic-staff/odontogram', [OdontogramController::class, 'index'])
    ->middleware(['auth'])
    ->name('clinic-staff.odontogram');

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

Route::prefix('student')->group(function () {
    Route::middleware('auth:student')->group(function () {
        Route::get('/profile/complete', [ProfileCompletionController::class, 'edit'])
            ->name('student.profile.complete');
        Route::post('/profile/complete', [ProfileCompletionController::class, 'update'])
            ->name('student.profile.complete.store');
    });

    Route::middleware(['auth:student', 'profile.complete'])->group(function () {
        Route::get('/home', [PatientHomeController::class, 'show'])
            ->name('student.home');

        Route::get('/account', [PatientAccountController::class, 'edit'])
            ->name('student.account.edit');
        Route::patch('/account', [PatientAccountController::class, 'update'])
            ->name('student.account.update');
        Route::put('/account/password', [PatientAccountController::class, 'updatePassword'])
            ->name('student.account.password');
        Route::patch('/account/preferences', [PatientAccountController::class, 'updatePreferences'])
            ->name('student.account.preferences');

        Route::get('/appointments', [StudentAppointmentController::class, 'index'])
            ->name('student.appointments.index');
        Route::get('/appointments/history', [StudentAppointmentController::class, 'apiHistory'])
            ->name('student.appointments.history');
        Route::post('/appointments', [StudentAppointmentController::class, 'store'])
            ->name('student.appointments.store');
        Route::patch('/appointments/{studentAppointment}/cancel', [StudentAppointmentController::class, 'cancel'])
            ->name('student.appointments.cancel');
        Route::patch('/appointments/{studentAppointment}/accept-reschedule', [StudentAppointmentController::class, 'acceptReschedule'])
            ->name('student.appointments.accept-reschedule');
        Route::patch('/appointments/{studentAppointment}/decline-reschedule', [StudentAppointmentController::class, 'declineReschedule'])
            ->name('student.appointments.decline-reschedule');
        Route::get('/appointments/notifications', [StudentAppointmentController::class, 'notifications'])
            ->name('student.appointments.notifications');
        Route::delete('/appointments/{notification}/dismiss-notification', [StudentAppointmentController::class, 'dismissNotification'])
            ->name('student.appointments.dismiss-notification');
    });
});

Route::prefix('employee')->group(function () {
    Route::middleware('auth:employee')->group(function () {
        Route::get('/profile/complete', [ProfileCompletionController::class, 'edit'])
            ->name('employee.profile.complete');
        Route::post('/profile/complete', [ProfileCompletionController::class, 'update'])
            ->name('employee.profile.complete.store');
    });

    Route::middleware(['auth:employee', 'profile.complete'])->group(function () {
        Route::get('/home', [PatientHomeController::class, 'show'])
            ->name('employee.home');

        Route::get('/account', [PatientAccountController::class, 'edit'])
            ->name('employee.account.edit');
        Route::patch('/account', [PatientAccountController::class, 'update'])
            ->name('employee.account.update');
        Route::put('/account/password', [PatientAccountController::class, 'updatePassword'])
            ->name('employee.account.password');
        Route::patch('/account/preferences', [PatientAccountController::class, 'updatePreferences'])
            ->name('employee.account.preferences');

        Route::get('/appointments', [StudentAppointmentController::class, 'index'])
            ->name('employee.appointments.index');
        Route::get('/appointments/history', [StudentAppointmentController::class, 'apiHistory'])
            ->name('employee.appointments.history');
        Route::post('/appointments', [StudentAppointmentController::class, 'store'])
            ->name('employee.appointments.store');
        Route::patch('/appointments/{studentAppointment}/cancel', [StudentAppointmentController::class, 'cancel'])
            ->name('employee.appointments.cancel');
        Route::patch('/appointments/{studentAppointment}/accept-reschedule', [StudentAppointmentController::class, 'acceptReschedule'])
            ->name('employee.appointments.accept-reschedule');
        Route::patch('/appointments/{studentAppointment}/decline-reschedule', [StudentAppointmentController::class, 'declineReschedule'])
            ->name('employee.appointments.decline-reschedule');
        Route::get('/appointments/notifications', [StudentAppointmentController::class, 'notifications'])
            ->name('employee.appointments.notifications');
        Route::delete('/appointments/{notification}/dismiss-notification', [StudentAppointmentController::class, 'dismissNotification'])
            ->name('employee.appointments.dismiss-notification');
    });
});

// Triggered by an external cron pinger (Render's free plan has no Cron Job
// service). Runs the scheduler and drains any queued jobs it produces —
// see docs/render-deploy notes / .env.example for CRON_SECRET setup.
Route::get('/internal/run-scheduled-tasks', function (Request $request) {
    $token = config('services.cron.token');

    abort_if(blank($token) || ! hash_equals($token, (string) $request->header('X-Cron-Token')), 403);

    Artisan::call('schedule:run');

    // The drain runs inside this web request, so it is bounded rather than
    // allowed to run to empty: --max-time keeps it comfortably under a request
    // timeout and leaves any remainder in the `jobs` table for the next tick.
    // --tries=3 matters as much — the old --tries=1 overrode each job's own
    // $tries, so a single provider timeout dropped a notification into
    // failed_jobs permanently.
    Artisan::call('queue:work', [
        '--stop-when-empty' => true,
        '--tries' => 3,
        '--backoff' => 30,
        '--timeout' => 30,
        '--max-time' => 45,
        '--max-jobs' => 50,
    ]);

    return response()->json(['ok' => true]);
})->name('internal.run-scheduled-tasks');

require __DIR__.'/auth.php';
