<?php

namespace App\Policies;

use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Models\User;

class PatientMedicalInfoPolicy
{
    public function view(Student $student, PatientMedicalInfo $patientMedicalInfo): bool
    {
        return $student->student_number === $patientMedicalInfo->student_number;
    }

    public function manage(User $user, PatientMedicalInfo $patientMedicalInfo): bool
    {
        return true;
    }
}
