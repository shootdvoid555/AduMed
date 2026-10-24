<?php

use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsRefreshService;
use App\Support\Analytics\AnalyticsTables as T;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

function anStudent(int $number, string $college = 'College of Engineering'): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Student '.$number,
        'password' => 'password',
        'college_id' => collegeId($college),
        'department' => 'Dept',
        'is_enrolled' => true,
        'is_active' => true,
    ]);
}

/** @param  array<int, string>  $symptoms */
function anVisit(int $studentNumber, int $daysAgo, array $symptoms, array $extra = []): StudentAppointment
{
    return StudentAppointment::create(array_merge([
        'student_number' => $studentNumber,
        'appointment_date' => $daysAgo === 0 ? now()->startOfDay() : now()->subDays($daysAgo)->setTime(9, 0),
        'chief_complaint' => 'Visit',
        'appointment_type' => 'General',
        'source' => 'walk_in',
        'consultation_symptoms' => $symptoms ? [['body_region' => 'General', 'symptoms' => $symptoms]] : null,
        'status' => 'completed',
    ], $extra));
}

function anFact(int $id): ?object
{
    return DB::table(T::table(T::FACT_CONSULTATION))->where('consultation_id', $id)->first();
}

/**
 * Registers a symptom as already reviewed and tracked, as if an admin had
 * done so via Outbreak Symptom Eligibility. Needed because symptoms now
 * default to untracked/unreviewed on first discovery — tests whose actual
 * subject is something else (episode windows, follow-up exclusion, branch
 * combination, ...) use this to put the symptom in the "eligible" state
 * that behavior assumes, so they keep testing what they were written to
 * test instead of silently passing because nothing is tracked by default.
 */
function trackedSymptom(string $displayName): void
{
    $normalized = mb_strtolower(trim(preg_replace('/\s+/', ' ', $displayName)));

    DB::table(T::table(T::DIM_SYMPTOM))->insertOrIgnore([
        'name' => $displayName,
        'display_name' => $displayName,
        'normalized_name' => $normalized,
        'is_tracked' => true,
        'reviewed_at' => now(),
    ]);
}

it('creates a fact row with a case for a completed consultation with a tracked symptom', function () {
    trackedSymptom('Fever');
    trackedSymptom('Cough');
    anStudent(202300001);
    $visit = anVisit(202300001, 1, ['Fever', 'cough']);

    $fact = anFact($visit->id);

    expect($fact)->not->toBeNull()
        ->and((bool) $fact->is_case)->toBeTrue()
        ->and((bool) $fact->has_infectious_symptom)->toBeTrue()
        ->and($fact->source)->toBe('walk_in');
    expect(DB::table(T::table(T::FACT_SYMPTOM))->where('consultation_id', $visit->id)->count())->toBe(2);
});

it('ignores consultations that are not completed or are dental', function () {
    anStudent(202300002);
    $pending = anVisit(202300002, 1, ['Fever'], ['status' => 'pending']);
    $dental = anVisit(202300002, 2, ['Fever'], ['appointment_type' => 'Cleaning']);

    expect(anFact($pending->id))->toBeNull()
        ->and(anFact($dental->id))->toBeNull();
});

it('counts the same patient and symptom within seven days as one case', function () {
    trackedSymptom('Fever');
    anStudent(202300003);
    $first = anVisit(202300003, 6, ['Fever']);
    $second = anVisit(202300003, 3, ['Fever']);
    $later = anVisit(202300003, 0, ['Fever']); // 6 days after the first: still the same episode

    expect((bool) anFact($first->id)->is_case)->toBeTrue()
        ->and((bool) anFact($second->id)->is_case)->toBeFalse()
        ->and((bool) anFact($later->id)->is_case)->toBeFalse();
});

it('starts a new episode once the episode window has passed', function () {
    trackedSymptom('Fever');
    anStudent(202300004);
    $first = anVisit(202300004, 20, ['Fever']);
    $relapse = anVisit(202300004, 5, ['Fever']);

    expect(AnalyticsRefreshService::EPISODE_WINDOW_DAYS)->toBe(7)
        ->and((bool) anFact($first->id)->is_case)->toBeTrue()
        ->and((bool) anFact($relapse->id)->is_case)->toBeTrue();
});

it('treats a different symptom as its own episode', function () {
    trackedSymptom('Fever');
    trackedSymptom('Cough');
    anStudent(202300005);
    $first = anVisit(202300005, 2, ['Fever']);
    $second = anVisit(202300005, 1, ['Fever', 'Cough']);

    $symptomCases = DB::table(T::table(T::FACT_SYMPTOM).' as fs')
        ->join(T::table(T::DIM_SYMPTOM).' as s', 's.symptom_key', '=', 'fs.symptom_key')
        ->where('fs.consultation_id', $second->id)
        ->pluck('fs.is_case', 's.name');

    expect((bool) $symptomCases['Fever'])->toBeFalse()
        ->and((bool) $symptomCases['Cough'])->toBeTrue()
        ->and((bool) anFact($second->id)->is_case)->toBeTrue();
});

it('never counts a follow-up visit as a new case', function () {
    // Tracked up front so the assertion below demonstrates the follow-up
    // exclusion specifically, not the untracked-by-default policy.
    trackedSymptom('Fever');
    anStudent(202300006);
    $parent = anVisit(202300006, 1, []);
    $followUp = anVisit(202300006, 0, ['Fever'], ['parent_appointment_id' => $parent->id]);

    expect((bool) anFact($followUp->id)->is_case)->toBeFalse()
        ->and((bool) anFact($followUp->id)->is_follow_up)->toBeTrue()
        ->and((bool) anFact($parent->id)->is_case)->toBeFalse();
});

it('adds a symptom it has never seen to the dimension automatically, untracked and unreviewed', function () {
    anStudent(202300007);
    $visit = anVisit(202300007, 1, ['Stomach ache', 'Skin rash']);

    $rows = DB::table(T::table(T::FACT_SYMPTOM).' as fs')
        ->join(T::table(T::DIM_SYMPTOM).' as s', 's.symptom_key', '=', 'fs.symptom_key')
        ->where('fs.consultation_id', $visit->id)->orderBy('s.name')
        ->get(['s.name', 's.is_tracked', 's.reviewed_at']);

    expect($rows->pluck('name')->all())->toBe(['Skin Rash', 'Stomach Ache'])
        // A brand-new symptom is never automatically eligible for outbreak
        // monitoring just because a nurse was able to record it.
        ->and($rows->pluck('is_tracked')->map(fn ($v) => (bool) $v)->all())->toBe([false, false])
        ->and($rows->pluck('reviewed_at')->all())->toBe([null, null])
        ->and((bool) anFact($visit->id)->is_case)->toBeFalse();
});

it('normalizes symptom names so casing and spacing never create duplicates', function () {
    anStudent(202300020);
    anVisit(202300020, 5, ['COUGH ']);
    anStudent(202300021);
    anVisit(202300021, 4, ['cough']);
    anStudent(202300022);
    anVisit(202300022, 3, ['  Cough   ']);
    anStudent(202300023);
    anVisit(202300023, 2, ['Coughs']); // a different word is never merged or corrected

    $rows = DB::table(T::table(T::DIM_SYMPTOM))->orderBy('normalized_name')->get(['name', 'display_name', 'normalized_name']);

    expect($rows->pluck('normalized_name')->all())->toBe(['cough', 'coughs'])
        ->and($rows->pluck('display_name')->all())->toBe(['Cough', 'Coughs']);
});

it('keeps a symptom out of case counts when it is switched to untracked', function () {
    trackedSymptom('Fever');
    anStudent(202300030);
    anVisit(202300030, 3, ['Fatigue']);
    DB::table(T::table(T::DIM_SYMPTOM))->where('normalized_name', 'fatigue')->update(['is_tracked' => false]);
    $visit = anVisit(202300030, 1, ['Fatigue', 'Fever']);

    expect((bool) anFact($visit->id)->is_case)->toBeTrue() // Fever is tracked
        ->and((bool) DB::table(T::table(T::FACT_SYMPTOM).' as fs')
            ->join(T::table(T::DIM_SYMPTOM).' as s', 's.symptom_key', '=', 'fs.symptom_key')
            ->where('fs.consultation_id', $visit->id)->where('s.normalized_name', 'fatigue')->value('fs.is_case'))->toBeFalse();
});

it('keeps the symptom dimension and its is_tracked choice across a rebuild', function () {
    anStudent(202300031);
    anVisit(202300031, 1, ['Fatigue']);
    DB::table(T::table(T::DIM_SYMPTOM))->where('normalized_name', 'fatigue')->update(['is_tracked' => false]);

    app(AnalyticsRefreshService::class)->rebuild();

    expect((bool) DB::table(T::table(T::DIM_SYMPTOM))->where('normalized_name', 'fatigue')->value('is_tracked'))->toBeFalse();
});

it('stores the live college id on the affiliation row', function () {
    $student = anStudent(202300032);
    anVisit(202300032, 1, ['Fever']);

    $unit = DB::table(T::table(T::DIM_AFFILIATION))->where('unit_name', 'College of Engineering')->first();

    expect((int) $unit->college_id)->toBe((int) $student->college_id)->and($unit->department_id)->toBeNull();
});

it('stores a masked id and never a name or full id', function () {
    anStudent(202312391);
    anVisit(202312391, 1, ['Fever']);

    $patient = DB::table(T::table(T::DIM_PATIENT))->first();
    expect($patient->masked_id)->toBe('2023***91');

    $dump = json_encode(DB::table(T::table(T::DIM_PATIENT))->get()).json_encode(DB::table(T::table(T::FACT_CONSULTATION))->get());
    expect($dump)->not->toContain('202312391')->not->toContain('Student');
});

it('falls back to legacy_college and logs the consultation id only', function () {
    Log::spy();
    $student = anStudent(202300008);
    DB::table('students')->where('student_number', 202300008)->update(['college_id' => null, 'legacy_college' => 'Old Engineering']);
    $visit = anVisit(202300008, 1, ['Fever']);

    $unit = DB::table(T::table(T::DIM_AFFILIATION))->where('unit_name', 'Old Engineering')->first();

    expect($unit)->not->toBeNull()
        ->and(anFact($visit->id)->affiliation_key)->toBe($unit->affiliation_key);
    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => str_contains($message, 'legacy_college') && $context === ['consultation_id' => $visit->id]);
});

it('skips a row whose symptoms cannot be decrypted and keeps going', function () {
    Log::spy();
    anStudent(202300009);
    $bad = anVisit(202300009, 2, ['Fever']);
    DB::table('student_appointments')->where('id', $bad->id)->update(['consultation_symptoms' => 'not-a-valid-payload']);
    $good = anVisit(202300009, 1, ['Cough']);

    app(AnalyticsRefreshService::class)->rebuild();

    expect(anFact($bad->id))->toBeNull()
        ->and(anFact($good->id))->not->toBeNull();
    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $context === ['consultation_id' => $bad->id]);
});

it('rebuilds the same rows from scratch', function () {
    anStudent(202300010);
    anVisit(202300010, 3, ['Fever']);
    anVisit(202300010, 1, ['Cough']);
    $before = DB::table(T::table(T::FACT_CONSULTATION))->count();

    $processed = app(AnalyticsRefreshService::class)->rebuild();

    expect($processed)->toBe(2)->and(DB::table(T::table(T::FACT_CONSULTATION))->count())->toBe($before);
});

it('removes a consultation from analytics when it stops being completed', function () {
    anStudent(202300011);
    $visit = anVisit(202300011, 1, ['Fever']);
    expect(anFact($visit->id))->not->toBeNull();

    $visit->update(['status' => 'cancelled']);

    expect(anFact($visit->id))->toBeNull();
});

it('records employees under an office with their own population', function () {
    $employee = Employee::create([
        'employee_number' => 555001, 'first_name' => 'E', 'last_name' => 'One', 'password' => 'password',
        'department_id' => departmentId('Human Resources Office'), 'is_active' => true,
    ]);
    StudentAppointment::create([
        'employee_number' => $employee->employee_number, 'appointment_date' => now()->setTime(8, 0), 'status' => 'completed',
        'source' => 'online', 'appointment_type' => 'General',
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => ['Fever']]],
    ]);

    $unit = DB::table(T::table(T::DIM_AFFILIATION))->where('patient_type', 'employee')->where('unit_name', 'Human Resources Office')->first();

    expect($unit->unit_type)->toBe('office')->and($unit->population)->toBe(1);
});
