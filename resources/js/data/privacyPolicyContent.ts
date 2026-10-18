export type PrivacyPolicySection = {
    id: string;
    heading: string;
    paragraphs?: string[];
    bullets?: string[];
};

export const privacyPolicyEffectiveDate = '[EFFECTIVE DATE]';
export const privacyPolicyVersion = '1.0';

/**
 * Placeholder copy. Replace with the content from
 * MedInfo_Data_Privacy_Policy.docx without touching PrivacyPolicy.vue.
 */
export const privacyPolicySections: PrivacyPolicySection[] = [
    {
        id: 'introduction',
        heading: '1. Introduction',
        paragraphs: [
            'This Data Privacy Policy explains how the AdU Clinic Management System (AdU CMS) collects, uses, stores, and protects personal and health information of students, employees, and staff who use this system.',
        ],
    },
    {
        id: 'information-we-collect',
        heading: '2. Information We Collect',
        paragraphs: ['We may collect the following categories of information:'],
        bullets: [
            'Identity information (name, student/employee number, date of birth)',
            'Contact information (email address, phone number)',
            'Health and medical records (consultations, dental records, prescriptions, immunization history)',
            'Appointment and scheduling records',
        ],
    },
    {
        id: 'how-we-use-information',
        heading: '3. How We Use Your Information',
        paragraphs: ['Information collected is used to:'],
        bullets: [
            'Provide medical and dental consultation services',
            'Schedule and manage appointments',
            'Monitor health trends and respond to outbreaks',
            'Comply with applicable laws and university policies',
        ],
    },
    {
        id: 'data-sharing',
        heading: '4. Data Sharing and Disclosure',
        paragraphs: [
            'Personal and health data is only shared with authorized clinic staff and university offices on a need-to-know basis, and as required by law.',
        ],
    },
    {
        id: 'data-retention',
        heading: '5. Data Retention',
        paragraphs: [
            'Health and medical records are retained for [RETENTION PERIOD] in accordance with applicable regulations, after which they are securely archived or disposed of.',
        ],
    },
    {
        id: 'data-security',
        heading: '6. Data Security',
        paragraphs: [
            'We implement administrative, technical, and physical safeguards to protect personal and health information from unauthorized access, use, or disclosure.',
        ],
    },
    {
        id: 'your-rights',
        heading: '7. Your Rights',
        paragraphs: ['As a data subject, you have the right to:'],
        bullets: [
            'Be informed about how your data is processed',
            'Access your personal and health records',
            'Request correction of inaccurate data',
            'Object to or request erasure of data, subject to legal and medical record-keeping requirements',
        ],
    },
    {
        id: 'contact-us',
        heading: '8. Contact Us',
        paragraphs: [
            'For questions, concerns, or requests regarding this policy, please contact our Data Protection Officer:',
        ],
        bullets: [
            'Name: [DPO NAME]',
            'Email: [DPO EMAIL]',
            'Office: [DPO OFFICE]',
            'Phone: [DPO PHONE]',
        ],
    },
];
