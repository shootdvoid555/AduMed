<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\Student;
use App\Services\Audit\Audit;
use App\Support\Rbac\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/*
 * Audit::diff() runs after save(), when the model's "original" already holds
 * the new values. These pin that every caller records the real before value,
 * cast the same way as the after value.
 */

it('records real before and after values for a patient update', function () {
    Notification::fake();
    Student::create([
        'student_number' => 202606001,
        'first_name' => 'Old',
        'last_name' => 'Name',
        'email' => 'old@example.com',
        'password' => 'x',
        'birthdate' => '2001-02-03',
        'is_active' => true,
    ]);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202606001]), [
            'first_name' => 'New',
            'last_name' => 'Name',
            'birthdate' => '2001-02-04',
            'email' => 'new@example.com',
            'is_active' => false,
        ])->assertSessionHasNoErrors();

    $changes = AuditLog::where('action', AuditLog::PATIENT_UPDATED)->sole()->changes;

    expect($changes['first_name'])->toBe(['Old', 'New'])
        // Cast like the current value: a boolean, not the stored 1/0.
        ->and($changes['is_active'])->toBe([true, false])
        // Both sides serialized the same way (a cast date, not a raw string).
        ->and(Carbon::parse($changes['birthdate'][0])->setTimezone(config('app.timezone'))->toDateString())->toBe('2001-02-03')
        ->and(Carbon::parse($changes['birthdate'][1])->setTimezone(config('app.timezone'))->toDateString())->toBe('2001-02-04')
        ->and($changes['email'])->toBe('changed')
        ->and($changes)->not->toHaveKey('email_hash')
        ->and($changes)->not->toHaveKey('last_name');

    $json = json_encode($changes);
    expect($json)->not->toContain('old@example.com')
        ->and($json)->not->toContain('new@example.com');
});

it('records real before and after values for a staff update', function () {
    $nurse = staffUser(Role::NURSE);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $nurse->clinicStaff), ['is_active' => false])
        ->assertRedirect();

    expect(AuditLog::where('action', AuditLog::STAFF_UPDATED)->sole()->changes)
        ->toBe(['is_active' => [true, false]]);
});

it('records real before and after values for a clinic update', function () {
    $clinic = Clinic::create(['name' => 'Annex', 'is_active' => true, 'accepts_appointments' => true, 'services' => ['General']]);

    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->patch(route('clinic.management.update', $clinic), ['name' => 'Annex B', 'accepts_appointments' => false])
        ->assertRedirect();

    $changes = AuditLog::where('action', AuditLog::CLINIC_CHANGED)->sole()->changes;

    expect($changes['event'])->toBe('updated')
        ->and($changes['name'])->toBe(['Annex', 'Annex B'])
        ->and($changes['accepts_appointments'])->toBe([true, false]);
});

it('keeps sensitive fields as "changed" without reading their stored values', function () {
    $student = Student::create([
        'student_number' => 202606002,
        'first_name' => 'A',
        'last_name' => 'B',
        'email' => 'a@example.com',
        'password' => 'x',
    ]);

    // Stored ciphertext that would throw if diff() tried to decrypt it.
    DB::table('students')->where('student_number', 202606002)->update(['email' => 'not-ciphertext']);
    $student = Student::find(202606002);
    $student->email = 'b@example.com';
    $student->password = 'y';
    $student->save();

    expect(Audit::diff($student))
        ->toMatchArray(['email' => 'changed', 'password' => 'changed']);
});
