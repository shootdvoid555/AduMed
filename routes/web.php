<?php

use App\Http\Controllers\StudentAppointments\StudentAppointmentController;
use App\Http\Controllers\StudentAuth\StudentAuthenticatedSessionController;
use App\Http\Controllers\ClinicStaffDashboardController;
use App\Http\Controllers\ClinicStaffClinicMasterScheduleController;
use App\Http\Controllers\DashboardInsightController;
use App\Http\Controllers\ProfileController;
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

// Clinic staff API for schedule management
Route::middleware('auth')->group(function () {
    Route::patch('/clinic/appointments/{studentAppointment}/approve', [\App\Http\Controllers\ClinicStaff\ClinicMasterScheduleApiController::class, 'approve'])
        ->name('clinic.appointments.approve');

    Route::patch('/clinic/appointments/{studentAppointment}/reject', [\App\Http\Controllers\ClinicStaff\ClinicMasterScheduleApiController::class, 'reject'])
        ->name('clinic.appointments.reject');

    Route::get('/clinic/availabilities', [\App\Http\Controllers\ClinicStaff\ClinicMasterScheduleApiController::class, 'indexAvailabilities'])
        ->name('clinic.availabilities.index');

    Route::post('/clinic/availabilities', [\App\Http\Controllers\ClinicStaff\ClinicMasterScheduleApiController::class, 'storeAvailability'])
        ->name('clinic.availabilities.store');

    Route::delete('/clinic/availabilities/{clinicAvailability}', [\App\Http\Controllers\ClinicStaff\ClinicMasterScheduleApiController::class, 'destroyAvailability'])
        ->name('clinic.availabilities.destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/odontogram-test', function () {
        return Inertia::render('OdontogramTest');
    })->name('odontogram.test');
    Route::post('/api/dashboard/insights', [DashboardInsightController::class, 'generate'])
        ->name('dashboard.insights');
});

Route::prefix('student')->group(function () {
    Route::get('/login', [StudentAuthenticatedSessionController::class, 'create'])
        ->name('student.login');

    Route::middleware('guest:student')->group(function () {
        Route::post('/login', [StudentAuthenticatedSessionController::class, 'store'])
            ->name('student.login.store');
    });

    Route::middleware('auth:student')->group(function () {
        Route::get('/appointments', [StudentAppointmentController::class, 'index'])
            ->name('student.appointments.index');
        Route::post('/appointments', [StudentAppointmentController::class, 'store'])
            ->name('student.appointments.store');
        Route::patch('/appointments/{studentAppointment}/cancel', [StudentAppointmentController::class, 'cancel'])
            ->name('student.appointments.cancel');
        Route::post('/logout', [StudentAuthenticatedSessionController::class, 'destroy'])
            ->name('student.logout');
    });
});

require __DIR__.'/auth.php';
