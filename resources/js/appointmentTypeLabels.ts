/**
 * Display-only labels for appointment_type / tooth-category values. The stored
 * value (sent to the backend, saved on the odontogram, compared in validation
 * rules) stays 'Cleaning' / 'Pasta' / 'General' — only what staff and patients
 * read on screen changes here.
 */
export const APPOINTMENT_TYPE_LABELS: Record<string, string> = {
    Cleaning: 'Dental prophylaxis (Cleaning)',
    Pasta: 'Dental filling (Pasta)',
    General: 'General',
};

export function appointmentTypeLabel(type: string): string {
    return APPOINTMENT_TYPE_LABELS[type] ?? type;
}
