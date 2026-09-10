<?php

namespace App\Policies;

use App\Models\DispensingRecord;
use App\Models\Student;
use App\Models\User;

class DispensingRecordPolicy
{
    public function view(Student $student, DispensingRecord $dispensingRecord): bool
    {
        return $student->student_number === $dispensingRecord->student_number;
    }

    public function manage(User $user, DispensingRecord $dispensingRecord): bool
    {
        return true;
    }
}
