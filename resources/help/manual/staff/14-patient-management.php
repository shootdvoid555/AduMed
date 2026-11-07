<?php

// Source: User Manual sections 4.5 and 5.3. The password reset and activation
// link actions need patient_account_admin in the app, so that sentence is
// gated on it rather than shown to everyone with patient_management.
return [
    'id' => 'patient-management',
    'title' => 'Patient Management',
    'permissions' => ['patient_management'],
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'Click Patient Management.',
            'Search by name or ID. Use the filter for patient type, department or college, and the sort menu.',
            'Click Manage on a patient to update their information.',
        ]],
        ['type' => 'p', 'permissions' => ['patient_account_admin'], 'text' => 'From Manage you can also reset the patient\'s password or send them a new activation link.'],
    ],
];
