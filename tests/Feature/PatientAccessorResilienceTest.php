<?php

use App\Models\PatientMedicalInfo;
use App\Models\Student;

it('returns null from patient() instead of throwing when the student is missing', function () {
    $student = Student::create([
        'student_number' => 900001,
        'first_name' => 'Missing',
        'last_name' => 'Student',
        'email' => 'missing-student@example.com',
        'password' => 'password',
    ]);

    $info = PatientMedicalInfo::create([
        'student_number' => $student->student_number,
        'medical_condition' => 'cough',
    ]);

    // student_number carries a cascadeOnDelete FK, so a missing student can't
    // actually happen through the app (or even be forced in a test, since
    // SQLite won't let the FK pragma toggle mid-transaction). Simulate the
    // resolved-but-missing relation directly to prove patient() degrades to
    // null rather than a fatal error if that invariant were ever broken.
    $info->setRelation('student', null);
    $info->setRelation('employee', null);

    expect($info->patient())->toBeNull();
});
