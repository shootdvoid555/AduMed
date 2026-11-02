export type PrivacyPolicySection = {
    id: string;
    heading: string;
    paragraphs?: string[];
    bullets?: string[];
};

export const privacyPolicyEffectiveDate = '2 November 2026';
export const privacyPolicyVersion = '1.1';

/**
 * The policy version patients consent against. Bump it only when a change
 * needs fresh consent: patients are blocked until they accept it again.
 *
 * Version history (policy -> consent):
 * - 1.0 -> 1.0: original privacy and consent disclosures.
 * - 1.1 -> 1.0: clarified the existing cookie, browser storage and
 *   third-party request disclosures; no new processing purposes or
 *   consent requirements.
 */
export const privacyConsentVersion = '1.0';

/**
 * Sourced from ACMS_Data_Privacy_Policy.pdf. The data retention section is
 * now confirmed. The Data Protection Officer section (14) and the website
 * consent statement block below are intentionally left out: the DPO section
 * until a name, email, office and phone are supplied, and the consent
 * statement is exported separately below as privacyConsentStatement for use
 * by the consent checkbox screens.
 */
export const privacyPolicySections: PrivacyPolicySection[] = [
    {
        id: 'introduction',
        heading: '1. Introduction',
        paragraphs: [
            'Adamson University (the "University") through its clinics operates ACMS, a web-based system for managing patient information, digital medical and dental records, online appointment scheduling, inventory monitoring, and local outbreak detection. This Data Privacy Policy explains what personal data ACMS collects, why it is collected, how it is used, who can see it, how it is protected, and the rights you have over it.',
            'This Policy is made in compliance with Republic Act No. 10173, the Data Privacy Act of 2012 (DPA), its Implementing Rules and Regulations, and the issuances of the National Privacy Commission (NPC). By signing in to or using ACMS, you acknowledge that you have read and understood this Policy.',
        ],
    },
    {
        id: 'scope',
        heading: '2. Scope and Who This Policy Covers',
        paragraphs: [
            'This Policy applies to all personal data processed through ACMS across the University clinics and branches, and covers:',
        ],
        bullets: [
            'Patients: students and employees who register with, book appointments at, or are attended to by the University clinics.',
            'Clinic users: the Clinic Director, physicians, dentists, nurses, and system administrators who operate the system.',
        ],
    },
    {
        id: 'personal-data-we-collect',
        heading: '3. Personal Data We Collect',
        paragraphs: [
            'We collect only the data needed to deliver clinic services. Health information is classified as sensitive personal information under the DPA and is given a higher level of protection.',
        ],
        bullets: [
            'Identity and contact data (full name, student or employee number, birthdate, email address, college or department, employee department assignment): from registration by clinic staff, or your own account.',
            'Account and access data (username, institutional credentials, assigned role, clinic branch assignment, login activity): from account creation and sign-in.',
            'Appointment data (requested service, preferred date and time, concern details, appointment status, notification history): from your booking through the patient portal.',
            'Clinical and triage data (vital signs, reported symptoms, consultation notes, diagnosis, prescriptions, medicines or supplies dispensed): from clinic personnel during consultation and triage.',
            'Dental records (dental remarks, treatments, and odontogram markings): from dentists.',
            'Annual Physical Examination (APE) data (uploaded results such as blood counts, x-ray, and laboratory results, physician remarks, clearance status): from you and clinic staff through the APE Compliance module.',
            'Uploaded documents (scanned or digital copies of paper-based medical records): from clinic personnel and patients.',
            'Technical and audit data (timestamps of bookings and record updates, user actions traceable to an account, email delivery status): generated automatically by the system.',
        ],
    },
    {
        id: 'why-we-process-your-data',
        heading: '4. Why We Process Your Data',
        paragraphs: [
            'Your data is processed only for the following declared and specific purposes:',
        ],
        bullets: [
            'Verifying your identity and applying role-based access to the system.',
            'Creating and maintaining your digital patient profile and medical and dental records.',
            'Scheduling, approving, rescheduling, and cancelling appointments, and sending related notifications.',
            'Providing medical and dental consultation, triage, and treatment, including the dispensing of medicines and supplies.',
            'Monitoring Annual Physical Examination compliance of employees and student assistants.',
            'Managing clinic inventory, including stock levels, expiry dates, and distribution between branches.',
            'Detecting possible disease clusters on campus through the local outbreak warning module (see Section 5).',
            'Generating clinical, inventory, and operational reports for clinic administration.',
        ],
    },
    {
        id: 'legal-basis',
        heading: 'Legal Basis',
        paragraphs: [
            'Processing is based on your consent where required, on the need to provide health care and medical treatment, on the protection of life and health of individuals and the campus community, and on compliance with legal obligations, in line with Sections 12 and 13 of the DPA.',
        ],
    },
    {
        id: 'outbreak-warning',
        heading: '5. Local Outbreak Warning and Analytics',
        paragraphs: [
            'ACMS includes an early warning module that uses symptom information recorded during triage. To detect unusual increases in illness, the system:',
        ],
        bullets: [
            'Computes an attack rate by dividing the number of new cases with similar infectious symptoms within a period by the population of the affected college or department, multiplied by 100.',
            "Compares each symptom's current daily count against a seven-day baseline, using the mean and standard deviation, and raises an Outbreak alert when the count reaches at least three standard deviations above the mean and at least three cases.",
            'Compares the attack rate with an alert threshold percentage set by the system administrator, and sends an alert to the Clinic staff when it is exceeded.',
        ],
    },
    {
        id: 'outbreak-warning-note',
        heading: '',
        paragraphs: [
            'The dashboard and alerts present aggregated counts and trends per symptom and per college or department. They are intended to guide health advisories and containment measures, not to identify or single out individuals. An alert does not diagnose any person, and no automated decision with legal or similar effect on an individual is made solely on the basis of this module. Where a group is very small, the Clinic Director should avoid disclosing information that could reveal who the affected individuals are.',
        ],
    },
    {
        id: 'who-can-access-your-data',
        heading: '6. Who Can Access Your Data',
        paragraphs: [
            'Access is controlled through Role-Based Access Control (RBAC) and follows the principle of least privilege.',
        ],
        bullets: [
            'Patients (students and employees): your own appointment booking, appointment history, notifications, and APE document submission and status only.',
            'Nurses: patient information management, updating digital medical records, triage entries, and viewing the appointment schedule.',
            'Physicians and dentists: appointment schedules, clinical triage data, digital medical records, previous patient records, and dental records and odontogram.',
            'Clinic Director: oversight of the system, outbreak analytics and alerts, reports, and inventory and compliance summaries.',
            'System administrator: account and role management, branch assignment, system settings, and notification configuration. Administrators do not use clinical records except where needed for technical support.',
        ],
    },
    {
        id: 'who-can-access-your-data-note',
        heading: '',
        paragraphs: [
            "Clinic personnel are bound by professional confidentiality and by the University's data protection rules. Every action is logged to a specific user account to support accountability.",
        ],
    },
    {
        id: 'sharing-and-disclosure',
        heading: '7. Sharing and Disclosure',
        paragraphs: [
            'The University does not sell, rent, or trade your personal data. Your data is not shared with external health institutions through ACMS. Disclosure may occur only:',
        ],
        bullets: [
            'Among authorized clinic personnel across University clinic branches, as needed for your care.',
            'To our service providers, acting as personal information processors under written agreements and only on our instructions, namely the cloud database and hosting providers, and the email delivery service used to send notifications.',
            'When you give written consent.',
            'When required by law, a lawful order of a court or government agency, or to protect life and health in an emergency.',
        ],
    },
    {
        id: 'sharing-and-disclosure-note',
        heading: '',
        paragraphs: [
            'Reports and analytics shared within the University are aggregated and do not identify individual patients unless identification is necessary for care and permitted by law.',
        ],
    },
    {
        id: 'notifications',
        heading: '8. Notifications',
        paragraphs: [
            'ACMS sends appointment confirmations, reschedule notices, and reminders through in-system notifications, and email. These messages contain only the minimum information needed and avoid stating diagnoses or sensitive clinical details. Make sure your contact details are correct so messages reach only you. Contact the clinic if you wish to change your preferred contact details.',
        ],
    },
    {
        id: 'data-retention',
        heading: '9. How Long We Keep Your Data',
        paragraphs: [
            'Your personal data is kept only for as long as it is needed for the purposes stated in this Policy.',
            'ACMS is currently being used for the implementation and final testing of a Capstone 2 project. After the Capstone 2 project is finished, all data collected during the implementation and final testing, including user accounts, personal information, appointment records, clinical and dental records, uploaded documents, and any other data entered into the system, will be permanently deleted.',
        ],
    },
    {
        id: 'how-we-protect-your-data',
        heading: '10. How We Protect Your Data',
        paragraphs: [
            'The University applies organizational, physical, and technical safeguards appropriate to the sensitivity of health data, including:',
        ],
        bullets: [
            'Role-Based Access Control and authenticated sign-in, with separate login portals for clinic personnel and patients.',
            'Encrypted connections between your browser and the system using SSL/TLS.',
            'Storage in a managed PostgreSQL database with access restricted by role.',
            'Audit logging of bookings and record updates so that actions can be traced to a user.',
            'Confirmation prompts before important information is deleted, and data recovery measures for system failures.',
            'Controlled uploads for APE and paper-record documents.',
            'Confidentiality undertakings and privacy awareness for clinic personnel, and review of user accounts when staff roles change.',
        ],
    },
    {
        id: 'personal-data-breach',
        heading: 'Personal Data Breach',
        paragraphs: [
            'Please protect your account by keeping your credentials private, signing out on shared computers, and reporting any suspicious activity immediately.',
            'In case of a personal data breach that is likely to pose a real risk of serious harm to you, the University will notify the National Privacy Commission and the affected individuals within seventy-two (72) hours from knowledge of the breach, as required by the DPA and NPC rules, and will take steps to contain and address it.',
        ],
    },
    {
        id: 'your-rights-as-a-data-subject',
        heading: '11. Your Rights as a Data Subject',
        paragraphs: ['Under the DPA you have the right to:'],
        bullets: [
            'Be informed about the processing of your personal data.',
            'Access your personal data and obtain a copy of your records.',
            'Object to processing, including where consent is the basis, and to withdraw consent, subject to legal and medical record-keeping requirements.',
            'Rectify inaccurate or incomplete data.',
            'Erasure or blocking of data that is unlawfully obtained, no longer necessary, or being processed in violation of your rights, subject to record retention rules for medical records.',
            'Data portability where applicable.',
            'Damages for harm suffered due to inaccurate, incomplete, outdated, false, unlawfully obtained, or unauthorized use of your data.',
            'Lodge a complaint with the National Privacy Commission (www.privacy.gov.ph).',
        ],
    },
    {
        id: 'your-rights-note',
        heading: '',
        paragraphs: [
            'To exercise these rights, contact the University clinic. We will respond within a reasonable period and may ask you to verify your identity first.',
        ],
    },
    {
        id: 'consent',
        heading: '12. Consent',
        paragraphs: [
            'When your profile is first created, or when you first sign in to the patient portal, you will be asked to acknowledge this Policy and give consent to the processing of your personal and sensitive personal information for the purposes stated above. Consent is voluntary and may be withdrawn by written request. Withdrawal does not affect processing already done, and clinical records may still be retained where required by law. Consent for minors, if any are served, shall be given by a parent or legal guardian.',
        ],
    },
    {
        id: 'cookies',
        heading: '13. Cookies and Similar Technologies',
        paragraphs: [
            'ACMS uses only the cookies needed to keep you signed in and to protect your account. It does not use advertising, analytics, or tracking cookies.',
        ],
        bullets: [
            'Session cookie: keeps your visit secure and, once you sign in, keeps you signed in. It expires after 120 minutes without activity, and signing out ends your signed-in session.',
            'Security cookie (XSRF-TOKEN): helps confirm that forms you submit actually came from you, protecting your account from forged requests.',
            'Display preferences (clinic personnel only): your browser remembers which sidebar sections you collapsed, your preferred report paper size and orientation, and when you last opened each report. These stay on your device, contain no personal or health information, and are not sent to the system.',
            'Web fonts: pages load their font from Bunny Fonts (fonts.bunny.net), which receives your IP address and basic browser details in order to deliver the font. According to Bunny, it sets no cookies and does not store this information.',
        ],
    },
    {
        id: 'cookies-note',
        heading: '',
        paragraphs: [
            'You can view or delete cookies and stored site data through your browser settings. Blocking the session and security cookies will prevent you from signing in to ACMS. Clearing cookies signs you out. Clearing other stored site data resets your saved display preferences. If you use a shared computer, always sign out when you finish.',
        ],
    },
    // {
    //     id: 'dpo-and-contact',
    //     heading: '14. Data Protection Officer and Contact',
    //     paragraphs: [
    //         'Questions, concerns, requests, and complaints about this Policy or the handling of your data may be sent to:',
    //     ],
    //     bullets: [
    //         'Data Protection Officer: [Name], Adamson University',
    //         'Email: [dpo email address]',
    //         'Office: Center for Health Services, Adamson University, [address]',
    //         'Phone: [contact number]',
    //     ],
    // },
    {
        id: 'changes-to-this-policy',
        heading: '14. Changes to This Policy',
        paragraphs: [
            'This Policy may be updated to reflect changes in the system, University policy, or law. The latest version will be posted on the ACMS website with its effective date, and significant changes will be announced through the system. Continued use of ACMS after an update means you accept the revised Policy.',
        ],
    },
    // {
    //     id: 'consent-statement',
    //     heading: 'Consent Statement (for display on the website)',
    //     paragraphs: [
    //         '"I have read and understood the Adamson University ACMS Data Privacy Policy. I voluntarily consent to the collection, use, storage, and sharing of my personal and sensitive personal information, including my health information, by the Adamson University clinics through ACMS for the purposes stated in the Policy, in accordance with the Data Privacy Act of 2012 (RA 10173)."',
    //     ],
    // },
];

export const privacyConsentStatement =
    'I have read and understood the Adamson University ACMS Data Privacy Policy. I voluntarily consent to the collection, use, storage, and sharing of my personal and sensitive personal information, including my health information, by the Adamson University clinics through ACMS for the purposes stated in the Policy, in accordance with the Data Privacy Act of 2012 (RA 10173).';
