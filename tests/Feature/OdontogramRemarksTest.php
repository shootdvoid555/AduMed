<?php

use App\Models\ClinicStaff;
use App\Models\DentalRecord;
use App\Models\Student;
use App\Models\User;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;

function remarksDentist(): User
{
    $user = User::create([
        'name' => 'Dr. Molar',
        'email' => 'dr.molar@example.com',
        'password' => 'password',
    ]);

    ClinicStaff::create([
        'user_id' => $user->id,
        'role' => Role::DENTIST,
        'is_active' => true,
    ]);

    return $user;
}

function remarksStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Rem',
        'last_name' => 'Arks',
        'password' => 'password',
        'college_id' => collegeId('College of Science'),
        'department' => 'Biology',
        'is_enrolled' => true,
    ]);
}

function saveOdontogram(User $staff, int $number, ?string $remarks)
{
    return test()->actingAs($staff)->postJson(route('odontogram.record.store'), [
        'student_number' => $number,
        'chart' => ['11' => ['top' => 'Cleaning']],
        'remarks' => $remarks,
    ]);
}

it('saves remarks encrypted on the dental record for that visit', function () {
    $staff = remarksDentist();
    remarksStudent(20230001);

    saveOdontogram($staff, 20230001, 'Mild gingivitis, advised flossing.')->assertOk();

    $record = DentalRecord::sole();
    expect($record->remarks)->toBe('Mild gingivitis, advised flossing.');
    expect(DB::table('dental_records')->where('id', $record->id)->value('remarks'))
        ->not->toBe('Mild gingivitis, advised flossing.');
});

it('keeps remarks separate per visit and per patient', function () {
    $staff = remarksDentist();
    remarksStudent(20230001);
    remarksStudent(20230002);

    saveOdontogram($staff, 20230001, 'First visit')->assertOk();
    saveOdontogram($staff, 20230001, 'Second visit')->assertOk();
    saveOdontogram($staff, 20230002, null)->assertOk();

    expect(DentalRecord::where('student_number', 20230001)->orderBy('id')->get()->pluck('remarks')->all())
        ->toBe(['First visit', 'Second visit']);
    expect(DentalRecord::where('student_number', 20230002)->sole()->remarks)->toBeNull();
});

it('returns dental remarks in the patient history', function () {
    $staff = remarksDentist();
    remarksStudent(20230001);

    saveOdontogram($staff, 20230001, 'Check molar next visit')->assertOk();

    $response = test()->actingAs($staff)
        ->getJson(route('clinical.patient.history', ['patientId' => 20230001]))
        ->assertOk();

    expect(collect($response->json('history') ?? $response->json())->firstWhere('category', 'dental')['dental_remarks'] ?? null)
        ->toBe('Check molar next visit');
});
