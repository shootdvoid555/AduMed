<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Services\Rbac\PermissionResolver;
use App\Support\Rbac\Permission;

class StudentAppointmentPolicy
{
    public function __construct(private readonly PermissionResolver $permissions)
    {
    }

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

    /**
     * Staff acting on a specific appointment. The route middleware already
     * checked that they hold a scheduling permission at all; this checks the
     * appointment is one they may touch.
     *
     * Branch: see PermissionResolver::canManageBranch() — own branch, any
     * branch for global staff, or another specific branch with the
     * cross-branch management permission. The branch-filter permission
     * widens what the Master Schedule shows, never what staff may change.
     *
     * Specialty: without the master schedule, a provider may act only on the
     * appointment types of the provider schedules they hold.
     */
    public function manage(User $user, StudentAppointment $studentAppointment): bool
    {
        $staff = $user->clinicStaff;

        if (! $staff) {
            return false;
        }

        if (! $this->permissions->canManageBranch($staff, $studentAppointment->clinic_branch)) {
            return false;
        }

        if ($this->permissions->has($staff, Permission::CLINIC_MASTER_SCHEDULE)) {
            return true;
        }

        $types = [];

        if ($this->permissions->has($staff, Permission::PHYSICIAN_SCHEDULE)) {
            $types = [...$types, ...StudentAppointment::typesForSpecialty('physician')];
        }

        if ($this->permissions->has($staff, Permission::DENTIST_SCHEDULE)) {
            $types = [...$types, ...StudentAppointment::typesForSpecialty('dentist')];
        }

        return in_array($studentAppointment->appointment_type, $types, true);
    }
}
