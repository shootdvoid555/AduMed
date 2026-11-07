<?php

// Source: User Manual section 6.3.
return [
    'id' => 'system-settings',
    'title' => 'System Settings',
    'permissions' => ['system_settings'],
    'blocks' => [
        ['type' => 'p', 'text' => 'Open System Settings. It has these sections:'],
        ['type' => 'list', 'items' => [
            'Outbreak attack rate threshold: the percentage at which ACMS raises an attack rate alert. Type a value from 0 to 100 and confirm the change.',
            'Academic terms: add a school year and semester with its start and end dates, and click Set active to make a term the current one. Only one term is active at a time.',
            'Symptom management: activate or deactivate the symptoms that clinicians can choose in a consultation.',
            'Outbreak symptom eligibility: choose which symptoms count towards outbreak detection.',
            'Population masterlist: upload the list of students and employees per college or office, preview it and then commit it. This list is used to compute attack rates.',
        ]],
        ['type' => 'list', 'permissions' => ['clinic_management'], 'items' => [
            'Clinic branches: add, edit or remove clinic branches.',
        ]],
    ],
];
