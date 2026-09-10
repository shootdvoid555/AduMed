<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;

class StudentAppointmentPolicy
{
    public function view(Student $student, StudentAppointment $studentAppointment): bool
    {
        return $student->student_number === $studentAppointment->student_number;
    }

    public function cancel(Student $student, StudentAppointment $studentAppointment): bool
    {
        return $this->view($student, $studentAppointment);
    }

    public function dismiss(Student $student, StudentAppointment $studentAppointment): bool
    {
        return $this->view($student, $studentAppointment);
    }

    public function manage(User $user, StudentAppointment $studentAppointment): bool
    {
        return true;
    }
}
