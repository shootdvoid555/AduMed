export interface ScheduledAppointment {
    id: number;
    full_name: string;
    id_number: string;
    student_number: string;
    scheduled_at: string;
    appointment_type: string;
    clinic_branch: string;
    reason: string | null;
    status: 'approved';
}

export type Specialty = 'physician' | 'dentist';

export interface ProviderSummary {
    thisMonth: number;
    today: number;
    pending: number;
}
