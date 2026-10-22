import type { IconName } from '@/Components/AppIcon.vue';
import { ASSETS, contact } from './contact';

export type QuickLinkTab = {
    title: string;
    text: string;
    icon: IconName;
};

export type LandingImageData = {
    src: string;
    alt: string;
    width: number;
    height: number;
};

export type HeroSlide =
    | { type: 'video'; src: string; fallbackImage: string }
    | { type: 'image'; src: string; alt: string };

export type AudienceCard = {
    title: string;
    text: string;
    icon: IconName;
};

export type ServiceItem = {
    id: string;
    title: string;
    text: string;
    image: LandingImageData;
    /** True when the artwork already has the title baked in, so the card renders image-only. */
    imageHasLabel?: boolean;
    enabled?: boolean;
};

export type ValuePoint = {
    label: string;
    icon: IconName;
    enabled?: boolean;
};

export type Step = {
    title: string;
    text: string;
};

export const landing = {
    hero: {
        title: 'Quality Health Care for Every Adamsonian',
        lead: 'Caring for the health and well-being of the Adamson community.',
        body: 'The health of our patients and the clinic team who care for them always comes first. Book visits, keep your records in one place, and help the clinic work from accurate, organized information.',
        trust: 'Secure, role-based access, designed in line with the Data Privacy Act (RA 10173).',
        primaryCta: {
            label: 'Book an Appointment',
            routeName: 'patient.login',
        },
        secondaryCta: { label: 'Clinic Personnel Login', routeName: 'login' },
        slides: [
            {
                type: 'video',
                src: `${ASSETS}/Header%20Carousel/acms-st-clinic-walkthrough.mp4`,
                fallbackImage: `${ASSETS}/Header%20Carousel/dental_room.jpg`,
            },
            {
                type: 'image',
                src: `${ASSETS}/Header%20Carousel/dental_room.jpg`,
                alt: "A dental treatment room with a dental chair and overhead equipment, next to the clinic's Lactation Room.",
            },
            {
                type: 'image',
                src: `${ASSETS}/Header%20Carousel/inventory.jpg`,
                alt: 'A clinic staff member reviewing the ACMS Items Record inventory list on a laptop.',
            },
            {
                type: 'image',
                src: `${ASSETS}/Header%20Carousel/wards1.jpg`,
                alt: "Curtained hospital ward beds labeled Bed 1 and Bed 2 in the clinic's Female Ward.",
            },
        ] satisfies HeroSlide[],
        imageDurationMs: 3000,
        transitionMs: 700,
        tabs: [
            {
                title: 'Appointments',
                text: 'Medical, dental, and APE visits, booked online.',
                icon: 'calendar',
            },
            {
                title: 'Trusted Clinic Personnel',
                text: 'Physicians, dentists, and nurses of the Center for Health Services.',
                icon: 'users',
            },
            {
                title: 'Digital Health Records',
                text: 'Secure records and document uploads.',
                icon: 'document',
            },
        ] satisfies QuickLinkTab[],
    },

    intro: {
        title: 'What is ACMS?',
        body: "ACMS, the Adamson University Clinic Management System, is the Center for Health Services' web-based system for managing patient information, appointments, and clinic operations across Adamson University's campus clinics. It gives students, employees, and clinic personnel one place to book visits, keep digital medical and dental records, and stay informed.",
    },

    about: {
        label: 'About CHS',
        titleLines: ['Center for', 'Health Services'],
        body: [
            "The Adamson University Center for Health Services (CHS) espouses the University's vision-mission guided by its core values. CHS is one with the entire Adamson community in delivering to its clientele, namely students, administration, and its entire workforce, optimal health services with a strong sense of responsibility, competency, efficiency, and professional conduct. The Spirit of St. Vincent de Paul serves as the department's inspiration in giving compassionate services to patients who need health care. The enhancement and maintenance of one's health through compassionate, proficient, and timely delivery of basic health services is further bolstered by the Center's continued development efforts in medical information and health education.",
        ],
        logo: {
            src: `${ASSETS}/Adamson%20University.svg`,
            alt: 'Adamson University Center for Health Services logo',
            width: 150,
            height: 150,
        } satisfies LandingImageData,
        video: {
            src: `${ASSETS}/clinic-mission.mp4`,
            poster: `${ASSETS}/clinic-mission-poster.jpg`,
            alt: 'Short clip of the Adamson University clinic',
        },
    },

    audiences: [
        {
            title: 'Students',
            text: 'Book medical and dental visits, track appointment history, and submit APE documents online.',
            icon: 'user-circle',
        },
        {
            title: 'Employees',
            text: 'Schedule consultations, monitor Annual Physical Examination compliance, and manage your records.',
            icon: 'users',
        },
        {
            title: 'Clinic Staff',
            text: 'Manage triage, records, inventory, and clinic schedules from one role-based dashboard.',
            icon: 'stethoscope',
        },
    ] satisfies AudienceCard[],

    services: [
        {
            id: 'medical',
            title: 'Medical Consultation',
            text: 'In-person consultations with clinic physicians, with digital records kept for every visit.',
            image: {
                src: `${ASSETS}/Services%20Images/medical-consultation-card.png`,
                alt: 'Medical Consultation service card showing the ACMS Clinical Triage screen.',
                width: 1024,
                height: 768,
            },
            imageHasLabel: true,
            enabled: true,
        },
        {
            id: 'dental',
            title: 'Dental Consultation',
            text: 'Dental visits with findings and treatments tracked on a digital odontogram.',
            image: {
                src: `${ASSETS}/Services%20Images/dental-consultation-card.png`,
                alt: 'Dental Consultation service card showing the ACMS Odontogram screen.',
                width: 1024,
                height: 768,
            },
            imageHasLabel: true,
            enabled: true,
        },
        {
            id: 'ape',
            title: 'Annual Physical Examination',
            text: 'Upload lab results and track APE clearance status online.',
            image: {
                src: `${ASSETS}/Services%20Images/ape-card.png`,
                alt: 'Annual Physical Examination service card showing the ACMS APE Compliance screen.',
                width: 1024,
                height: 768,
            },
            imageHasLabel: true,
            enabled: true,
        },
        // hidden for now, may return
        {
            id: 'odontogram',
            title: 'Digital Odontogram',
            text: 'An interactive dental chart that keeps findings and treatment history organized per patient.',
            image: {
                src: '/images/landing/odontogram.jpg',
                alt: 'Digital odontogram chart',
                width: 640,
                height: 480,
            },
            enabled: false,
        },
        // hidden for now, may return
        {
            id: 'inventory',
            title: 'Inventory Monitoring',
            text: 'Clinic staff track medicine and supply stock levels, expiry dates, and distribution between branches.',
            image: {
                src: '/images/landing/inventory.jpg',
                alt: 'Clinic medicine and supply inventory',
                width: 640,
                height: 480,
            },
            enabled: false,
        },
        // hidden for now, may return
        {
            id: 'outbreak',
            title: 'Health Monitoring and Outbreak Alerts',
            text: 'A staff-facing dashboard that flags unusual symptom trends per college or department, to guide health advisories.',
            image: {
                src: '/images/landing/staff.jpg',
                alt: 'Clinic staff reviewing health trend data',
                width: 640,
                height: 480,
            },
            enabled: false,
        },
    ] satisfies ServiceItem[],

    valueStrip: [
        { label: 'Online appointments', icon: 'calendar' },
        { label: 'Secure digital records', icon: 'document' },
        // hidden for now, may return
        { label: 'Dental odontogram', icon: 'tooth', enabled: false },
        // hidden for now, may return
        { label: 'Inventory monitoring', icon: 'box', enabled: false },
        { label: 'Role-based privacy', icon: 'shield' },
    ] satisfies ValuePoint[],

    steps: [
        {
            title: 'Sign in',
            text: 'Students and employees sign in to the patient portal with their student or employee number.',
        },
        {
            title: 'Book a visit',
            text: 'Choose a medical, dental, or APE appointment and pick a preferred date and time.',
        },
        {
            title: 'Get seen',
            text: 'Clinic staff record vitals, consultation notes, and any treatment during your visit.',
        },
        {
            title: 'Track your records',
            text: 'Review your appointment history and digital records anytime through the portal.',
        },
    ] satisfies Step[],

    privacy: {
        title: 'Privacy and Security',
        points: [
            'Role-based access control: each account only sees what its role needs.',
            'Encrypted connections between your browser and the system using SSL/TLS.',
            'Designed in line with the Data Privacy Act of 2012 (RA 10173).',
            'Read the full Data Privacy Policy for details on how your data is collected, used, and protected.',
        ],
    },

    contact,
};
