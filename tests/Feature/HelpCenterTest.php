<?php

use App\Models\Employee;
use App\Models\Student;
use App\Models\User;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function helpStaff(string $role, array $overrides = []): User
{
    $user = staffUser($role);

    foreach ($overrides as $key => $granted) {
        $user->clinicStaff->permissionOverrides()->create(['permission_key' => $key, 'granted' => $granted]);
    }

    return $user->fresh();
}

/** Visible manual section ids and FAQ item ids for a staff user. */
function helpFor(User $user): array
{
    $props = test()->actingAs($user)->get(route('help.index'))->assertOk()->inertiaProps();

    return [
        'manual' => array_column($props['manual'], 'id'),
        'faq' => array_merge(...array_map(fn ($c) => array_column($c['items'], 'id'), $props['faq'])),
        'raw' => $props,
    ];
}

function helpStudent(array $attributes = []): Student
{
    return Student::query()->create([
        'student_number' => 202600900,
        'first_name' => 'Help',
        'last_name' => 'Student',
        'email' => 'help.student@example.com',
        'password' => Hash::make('password'),
        'birthdate' => '2004-01-01',
        ...$attributes,
    ]);
}

it('renders the Help Center for staff', function () {
    $this->actingAs(staffUser(Role::NURSE))
        ->get(route('help.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Help/Index')
            ->where('audience', 'staff')
            ->where('helpRoute', 'help.index'));
});

it('redirects guests to log in', function () {
    $this->get(route('help.index'))->assertRedirect(route('login'));
});

it('shows each role the manual sections its default permissions open', function (string $role, array $expected) {
    expect(helpFor(staffUser($role))['manual'])->toEqual($expected);
})->with([
    'nurse' => [Role::NURSE, ['getting-started', 'dashboard', 'master-schedule', 'traffic-status', 'patient-registration', 'clinical-triage', 'dispense-medicine', 'inventory', 'physician-schedule', 'dentist-schedule', 'reports']],
    'physician' => [Role::PHYSICIAN, ['getting-started', 'clinical-triage', 'dispense-medicine', 'new-consultation', 'physician-schedule', 'ape-compliance', 'patient-management', 'reports']],
    'dentist' => [Role::DENTIST, ['getting-started', 'dentist-schedule', 'odontogram', 'patient-management', 'reports']],
    'director' => [Role::DIRECTOR, ['getting-started', 'dashboard', 'master-schedule', 'traffic-status', 'patient-registration', 'clinical-triage', 'dispense-medicine', 'new-consultation', 'inventory', 'physician-schedule', 'dentist-schedule', 'odontogram', 'ape-compliance', 'patient-management', 'staff-management', 'system-settings', 'reports']],
]);

it('adds a section when a permission is granted individually', function () {
    $dentist = helpStaff(Role::DENTIST, [Permission::INVENTORY => true]);

    expect(helpFor($dentist)['manual'])->toContain('inventory')
        ->and(helpFor($dentist)['faq'])->toContain('no-receive-stocks');
});

it('removes a section when a role default is revoked', function () {
    $nurse = helpStaff(Role::NURSE, [Permission::INVENTORY => false]);
    $help = helpFor($nurse);

    expect($help['manual'])->not->toContain('inventory')
        ->and($help['faq'])->not->toContain('no-receive-stocks');
});

it('follows a permission change on the next visit', function () {
    $physician = staffUser(Role::PHYSICIAN);
    expect(helpFor($physician)['manual'])->not->toContain('odontogram');

    $physician->clinicStaff->permissionOverrides()->create(['permission_key' => Permission::ODONTOGRAM, 'granted' => true]);

    expect(helpFor($physician->fresh())['manual'])->toContain('odontogram');
});

it('accepts any of a section\'s permissions', function () {
    // Clinical Triage opens with clinical_triage or consultation_dispensing.
    $dentist = helpStaff(Role::DENTIST, [Permission::CLINICAL_TRIAGE => true]);

    expect(helpFor($dentist)['manual'])->toContain('clinical-triage')
        ->not->toContain('new-consultation');
});

it('keeps restricted FAQ items from staff without the permission', function () {
    $faq = helpFor(staffUser(Role::DENTIST))['faq'];

    expect($faq)->toContain('forgot-password', 'missing-menu', 'contact-clinic', 'print-export')
        ->not->toContain('patient-not-found', 'consultation-mistake', 'close-slot-pending', 'no-receive-stocks', 'outbreak-colors');
});

it('never sends text for a hidden module to the browser', function () {
    $props = $this->actingAs(staffUser(Role::DENTIST))->get(route('help.index'))->inertiaProps();

    expect(json_encode([$props['manual'], $props['faq']]))
        ->not->toContain('Outbreak attack rate threshold')
        ->not->toContain('Manage Availability');
});

it('gates sub-module blocks on their own permission', function () {
    $sections = fn (User $u) => collect(helpFor($u)['raw']['manual'])->keyBy('id');
    $text = fn ($section) => json_encode($section['blocks']);

    // Patient account actions need patient_account_admin, not patient_management.
    expect($text($sections(staffUser(Role::PHYSICIAN))['patient-management']))->not->toContain('reset the patient')
        ->and($text($sections(staffUser(Role::DIRECTOR))['patient-management']))->toContain('reset the patient');

    // Clinic branches are Super Admin (clinic_management) only.
    expect($text($sections(staffUser(Role::DIRECTOR))['system-settings']))->not->toContain('Clinic branches')
        ->and($text($sections(staffUser(Role::SUPER_ADMIN))['system-settings']))->toContain('Clinic branches');
});

it('drops cross-links to sections the viewer cannot open', function () {
    // Dispense Medicine links to Clinical Triage; a nurse without triage
    // but with dispensing must not get a dead link.
    $nurse = helpStaff(Role::NURSE, [Permission::CLINICAL_TRIAGE => false]);
    $dispense = collect(helpFor($nurse)['raw']['manual'])->firstWhere('id', 'dispense-medicine');

    expect(collect($dispense['blocks'])->where('type', 'see'))->toBeEmpty();
});

it('shows only the general guide to staff with no permissions', function () {
    $user = helpStaff(Role::DENTIST, collect(Role::DEFAULT_PERMISSIONS[Role::DENTIST])->mapWithKeys(fn ($p) => [$p => false])->all());

    expect(helpFor($user)['manual'])->toEqual(['getting-started']);
});

it('logs out deactivated staff instead of showing the Help Center', function () {
    $user = staffUser(Role::NURSE);
    $user->clinicStaff->update(['is_active' => false]);

    $this->actingAs($user)->get(route('help.index'))->assertRedirect(route('login'));
});

it('shows a regular student the patient guide without APE', function () {
    $this->actingAs(helpStudent(), 'student')
        ->get(route('student.help'))
        ->assertOk()
        ->assertInertia(function (Assert $page) {
            $page->component('Help/Index')->where('audience', 'patient')->where('helpRoute', 'student.help');
            $manual = array_column($page->toArray()['props']['manual'], 'id');
            $faq = array_merge(...array_map(fn ($c) => array_column($c['items'], 'id'), $page->toArray()['props']['faq']));

            expect($manual)->not->toContain('ape-compliance')->toContain('booking', 'history')
                ->and($faq)->toContain('no-ape-menu', 'contact-clinic')
                ->not->toContain('forgot-password');
        });
});

it('shows a student assistant the APE guide', function () {
    $this->actingAs(helpStudent(['is_student_assistant' => true]), 'student')
        ->get(route('student.help'))
        ->assertInertia(function (Assert $page) {
            $props = $page->toArray()['props'];
            $faq = array_merge(...array_map(fn ($c) => array_column($c['items'], 'id'), $props['faq']));

            expect(array_column($props['manual'], 'id'))->toContain('ape-compliance')
                ->and($faq)->not->toContain('no-ape-menu');
        });
});

it('shows an employee the APE guide', function () {
    $employee = Employee::query()->create([
        'employee_number' => 2026000900,
        'first_name' => 'Help',
        'last_name' => 'Employee',
        'email' => 'help.employee@example.com',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ]);

    $this->actingAs($employee, 'employee')
        ->get(route('employee.help'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('audience', 'patient')
            ->where('manual', fn ($manual) => collect($manual)->pluck('id')->contains('ape-compliance')));
});

it('keeps staff content out of the patient Help Center', function () {
    $props = $this->actingAs(helpStudent(), 'student')->get(route('student.help'))->inertiaProps();

    expect(strtolower(json_encode([$props['manual'], $props['faq']])))
        ->not->toContain('staff management')
        ->not->toContain('outbreak');
});

it('does not let a patient open the staff Help Center', function () {
    $this->actingAs(helpStudent(), 'student')->get(route('help.index'))->assertRedirect();
});
