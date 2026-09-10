<?php

namespace App\Policies;

use App\Models\DentalRecord;
use App\Models\Student;
use App\Models\User;

class DentalRecordPolicy
{
    public function view(Student $student, DentalRecord $dentalRecord): bool
    {
        return $student->student_number === $dentalRecord->student_number;
    }

    public function manage(User $user, DentalRecord $dentalRecord): bool
    {
        return true;
    }
}
