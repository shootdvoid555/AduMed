<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;

class StudentAppointmentPolicy
{
    public function view(Student|Employee $patient, StudentAppointment $studentAppointment): bool
    {
        if ($patient instanceof Student) {
            return $patient->student_number === $studentAppointment->student_number;
        }

        return $patient->employee_number === $studentAppointment->employee_number;
    }

    public function cancel(Student|Employee $patient, StudentAppointment $studentAppointment): bool
    {
        return $this->view($patient, $studentAppointment);
    }

    /**
     * Accept or decline a slot the clinic has offered. Ownership is the whole
     * check; whether the offer is still open is state, not authorization, and
     * is handled by the controller so the patient gets an explanation rather
     * than a 403.
     */
    public function respondToOffer(Student|Employee $patient, StudentAppointment $studentAppointment): bool
    {
        return $this->view($patient, $studentAppointment);
    }

    public function manage(User $user, StudentAppointment $studentAppointment): bool
    {
        return true;
    }
}
