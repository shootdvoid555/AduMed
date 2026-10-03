export interface ScheduledAppointment {
    id: number;
    full_name: string;
    id_number: string;
    student_number: number;
    scheduled_at: string;
    appointment_type: string;
    clinic_branch: string;
    reason: string | null;
    status: AppointmentStatus;
}

export type AppointmentStatus = 'approved' | 'completed' | 'missed';

export type Specialty = 'physician' | 'dentist';

export interface ProviderSummary {
    thisMonth: number;
    today: number;
    pending: number;
}
