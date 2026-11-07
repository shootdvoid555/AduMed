<?php

// Source: User Manual section 3.5 (patient lookup and history).
return [
    'id' => 'clinical-triage',
    'title' => 'Clinical Triage',
    'permissions' => ['clinical_triage', 'consultation_dispensing'],
    'blocks' => [
        ['type' => 'p', 'text' => 'Open Clinical then Clinical Triage to look up patients and see their history.'],
        ['type' => 'steps', 'items' => [
            'Type at least 2 characters of the patient ID, first name or last name in the search bar, then select the patient from the list. Search first name and last name separately.',
            'The patient card shows the name, ID, age, program, role, college and total visits.',
            'Use the history list to review past visits. Filter by All, Dental or General, and click a record to see its details.',
        ]],
        ['type' => 'p', 'text' => 'If the patient is not found, an amber panel lets you quick register them with a first name, last name and middle initial. Complete the full details later using Patient Registration.'],
        ['type' => 'see', 'section' => 'patient-registration', 'text' => 'Patient Registration'],
    ],
];
