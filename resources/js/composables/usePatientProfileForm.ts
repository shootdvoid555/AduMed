import { useForm } from '@inertiajs/vue3';

export interface PatientProfile {
    // Student-only; absent for employees.
    is_athlete?: boolean;
    sport?: string | null;
    is_student_assistant?: boolean;
    student_assistant_department?: string | null;
    // Employee-only; absent for students.
    department_id?: number | null;
    first_name: string | null;
    last_name: string | null;
    middle_initial: string | null;
    suffix: string | null;
    birthdate: string | null;
    email: string | null;
    phone: string | null;
}

// Shared by the first-login pages (required password change and the emailed
// activation link) so both present the same fields. `current_password` is only
// sent by the former; the activation link is authorised by its signature.
export function usePatientProfileForm(profile: PatientProfile) {
    return useForm({
        current_password: '',
        is_athlete: profile.is_athlete ?? false,
        sport: profile.sport ?? '',
        is_student_assistant: profile.is_student_assistant ?? false,
        student_assistant_department: profile.student_assistant_department ?? '',
        department_id: (profile.department_id ?? '') as number | '',
        first_name: profile.first_name ?? '',
        last_name: profile.last_name ?? '',
        middle_initial: profile.middle_initial ?? '',
        suffix: profile.suffix ?? '',
        birthdate: profile.birthdate ?? '',
        email: profile.email ?? '',
        phone: profile.phone ?? '',
        password: '',
        password_confirmation: '',
        verified: false,
    });
}

export type PatientProfileForm = ReturnType<typeof usePatientProfileForm>;
