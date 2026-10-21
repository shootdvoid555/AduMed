export const ASSETS =
    (import.meta.env.VITE_LANDING_ASSETS_URL as string | undefined) ?? '';

export type ClinicBranch = {
    name: string;
    extension: string;
};

/**
 * Single source for the Home page's contact section AND SiteFooter.vue.
 * clinicLocal is flagged [Confirm]: the extension table lists ST Main Clinic
 * as 200 while a separate "clinic local" of 320 was also given, and which
 * belongs to which has not been confirmed. The Director's extension (160) is
 * internal staff information and is intentionally left out of this file.
 */
export const contact = {
    clinicName: 'Adamson University Center for Health Services',
    address:
        'ST Clinic, 900 San Marcelino Street, Ermita, Manila, 1000 Metro Manila, Philippines',
    // Possible typo of "healthservices"; confirm spelling before publishing.
    email: 'healtservices@adamson.edu.ph',
    trunkline: '(02) 8524-2011',
    clinicLocal: '[Confirm]',
    hours: '[Confirm opening hours]',
    clinics: [
        { name: 'ST Main Clinic', extension: '200' },
        { name: 'CS Building Clinic', extension: '104' },
        { name: 'SV Building Clinic', extension: '300' },
    ] as ClinicBranch[],
};
