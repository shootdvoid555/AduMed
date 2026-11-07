export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string;
}

export interface ClinicStaffSummary {
    name: string | null;
    role: string | null;
    role_label: string | null;
    employee_id: string | null;
    clinic_branch: string | null;
    can_receive_stock: boolean;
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
    /** Route name of the Help Center for the signed-in portal — null for guests. */
    helpRoute: string | null;
    /** Appointments awaiting a staff decision; 0 for patients. */
    staffPendingAppointments: number;
};
