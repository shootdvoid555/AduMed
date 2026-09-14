export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string;
}

export interface ClinicStaffSummary {
    name: string | null;
    position: string | null;
    role: string | null;
    employee_id: string | null;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
        staff?: ClinicStaffSummary | null;
        permissions: string[];
        /** Route name to send this user to as "home" — null for guests. */
        landingRoute: string | null;
    };
    /** Appointments awaiting a staff decision; 0 for patients. */
    staffPendingAppointments: number;
};
