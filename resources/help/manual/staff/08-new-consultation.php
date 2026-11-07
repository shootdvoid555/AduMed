<?php

// Source: User Manual section 4.3.
return [
    'id' => 'new-consultation',
    'title' => 'New Consultation',
    'permissions' => ['consultation_dispensing'],
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'Open Clinical Triage and select the patient, or click the patient from your schedule.',
            'On the New Consultation tab, enter the vital signs: blood pressure and temperature. They are optional.',
            'Choose a body region, then search and pick the symptoms. Add more regions if needed. If a symptom is not in the list, click Add symptom to add it.',
            'Type remarks if needed. To record medicines given, search the inventory and set the quantities.',
            'Click save and read the summary. Confirm to save.',
        ]],
        ['type' => 'note', 'text' => 'A saved consultation cannot be edited afterward. Check the details carefully before you confirm.'],
        ['type' => 'see', 'section' => 'clinical-triage', 'text' => 'Clinical Triage'],
    ],
];
