<?php

/*
 * Help Center FAQ. Source: User Manual section 8 (questions) and section 9
 * (contact details). Each audience lists its own categories. An item may
 * carry `permissions` (any-of, staff only) or `apeEligible` (patients:
 * true = eligible only, false = ineligible only), and a category
 * that ends up empty after filtering is dropped.
 */

$contact = [
    'id' => 'getting-help',
    'title' => 'Getting Help',
    'items' => [
        [
            'id' => 'contact-clinic',
            'q' => 'Who do I contact if this guide does not solve my problem?',
            'blocks' => [
                ['type' => 'p', 'text' => 'Contact the Adamson University Center for Health Services.'],
                ['type' => 'table', 'head' => ['Contact', 'Details'], 'rows' => [
                    ['Address', 'ST Clinic, 900 San Marcelino Street, Ermita, Manila, 1000 Metro Manila, Philippines'],
                    ['Trunkline', '(02) 8524-2011'],
                    ['ST Main Clinic', 'Local 200'],
                    ['CS Building Clinic', 'Local 104'],
                    ['SV Building Clinic', 'Local 300'],
                ]],
                ['type' => 'note', 'text' => 'Please do not send your password or other private health details by email or chat.'],
            ],
        ],
    ],
];

return [
    'patient' => [
        [
            'id' => 'account-login',
            'title' => 'Account and Login',
            'items' => [
                ['id' => 'no-activation-email', 'q' => 'I did not receive my activation email.', 'a' => 'Check your spam or junk folder first. The link is valid for 7 days. If it is not there, ask the clinic staff to send a new activation link and confirm that your email address is correct.'],
                ['id' => 'activation-invalid', 'q' => 'My activation link says it is invalid.', 'a' => 'An activation link can be used only once and expires after 7 days. Ask the clinic staff for a new one.'],
                ['id' => 'locked-out', 'q' => 'I am locked out after several failed logins.', 'a' => 'After 5 failed attempts you must wait a short while before trying again. If you forgot your password, use Forgot your password on the login page.'],
            ],
        ],
        [
            'id' => 'booking',
            'title' => 'Booking',
            'items' => [
                ['id' => 'cannot-pick-slot', 'q' => 'Why can I not choose a date or time?', 'a' => 'Appointments are available Monday to Friday, not in the past and not more than 8 weeks ahead. You can only pick time slots that the clinic opened and that are not yet taken.'],
                ['id' => 'dental-limit', 'q' => 'Why can I not book a Cleaning or Pasta appointment?', 'a' => 'Dental visits are limited to one per semester, and Cleaning and Pasta share that one allowance. Semesters run from January to June and from July to December. A missed or completed visit still counts.'],
                ['id' => 'general-limit', 'q' => 'Why can I not book another General appointment?', 'a' => 'You can have at most 2 pending General appointments. Wait for the clinic to respond or cancel one.'],
            ],
        ],
        [
            'id' => 'appointments',
            'title' => 'Appointments',
            'items' => [
                ['id' => 'cancel-approved', 'q' => 'How do I cancel an approved appointment?', 'a' => 'You can cancel only pending appointments in the portal. To cancel an approved appointment, contact your clinic using the numbers under Getting Help.'],
                ['id' => 'missed', 'q' => 'What happens if I miss my appointment?', 'a' => 'ACMS marks it as Missed about 30 minutes after the scheduled time. For dental visits, this still uses your semester allowance.'],
                ['id' => 'ignored-reschedule', 'q' => 'I ignored a reschedule offer. What now?', 'a' => 'An offer expires after a few days (3 by default) and the appointment is then cancelled. Book a new appointment.'],
            ],
        ],
        [
            'id' => 'ape',
            'title' => 'APE Compliance',
            'items' => [
                // Only meaningful to someone who does not have the page.
                ['id' => 'no-ape-menu', 'q' => 'I do not see APE Compliance in my menu.', 'a' => 'APE Compliance is only for employees and for students who are student assistants.', 'apeEligible' => false],
            ],
        ],
        [
            'id' => 'privacy',
            'title' => 'Privacy',
            'items' => [
                ['id' => 'who-sees-records', 'q' => 'Who can see my health records?', 'a' => 'Only authorized clinic staff, according to their role. Read the Data Privacy Policy on the website for details.'],
            ],
        ],
        $contact,
    ],
    'staff' => [
        [
            'id' => 'account-access',
            'title' => 'Account and Access',
            'items' => [
                ['id' => 'forgot-password', 'q' => 'I forgot my staff password.', 'a' => 'Staff cannot reset their own password. Ask the Director to reset it in Staff Management.'],
                ['id' => 'missing-menu', 'q' => 'A menu item is missing from my sidebar.', 'a' => 'Menu items depend on your role and permissions. Ask the Director to review your permissions if you need that page.'],
            ],
        ],
        [
            'id' => 'clinical',
            'title' => 'Clinical',
            'items' => [
                ['id' => 'patient-not-found', 'q' => 'I cannot find a patient in Clinical Triage.', 'a' => 'Type at least 2 characters and search the first name and last name separately. If the patient is still not found, use the quick register panel or the Register Patient page.', 'permissions' => ['clinical_triage', 'consultation_dispensing']],
                ['id' => 'consultation-mistake', 'q' => 'I saved a consultation with a mistake.', 'a' => 'Saved consultations and dispensed medicines cannot be edited or undone in ACMS. Tell the Director so the correction can be handled.', 'permissions' => ['consultation_dispensing', 'dispensing']],
            ],
        ],
        [
            'id' => 'scheduling',
            'title' => 'Scheduling',
            'items' => [
                ['id' => 'close-slot-pending', 'q' => 'What happens when I close a slot that has pending requests?', 'a' => 'Those pending requests are rejected and the patients are notified. Approved appointments stay as they are.', 'permissions' => ['clinic_master_schedule']],
            ],
        ],
        [
            'id' => 'inventory',
            'title' => 'Inventory',
            'items' => [
                ['id' => 'no-receive-stocks', 'q' => 'Why do I not see Receive Stocks?', 'a' => 'Receive Stocks is only available to the main branch (ST Clinic) and to staff who work across all branches.', 'permissions' => ['inventory']],
            ],
        ],
        [
            'id' => 'outbreak',
            'title' => 'Outbreak Monitoring',
            'items' => [
                ['id' => 'outbreak-colors', 'q' => 'What do the outbreak colors mean?', 'a' => 'Quiet means nothing needs attention, amber means a warning should be reviewed, and red means an outbreak was flagged. Review the warning in Symptom clusters and Confirm or Dismiss it.', 'permissions' => ['overview']],
            ],
        ],
        [
            'id' => 'reports',
            'title' => 'Reports',
            'items' => [
                ['id' => 'print-export', 'q' => 'Can I print or export a report?', 'a' => 'You can print a report or save it as PDF with the Print button. Export is available for PDF and Excel.', 'permissions' => ['reports']],
            ],
        ],
        $contact,
    ],
];
