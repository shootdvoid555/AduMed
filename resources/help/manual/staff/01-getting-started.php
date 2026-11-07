<?php

// Source: User Manual sections 1.1, 1.4 and 3.1. Shown to every staff member.
return [
    'id' => 'getting-started',
    'title' => 'Getting Started',
    'permissions' => [],
    'blocks' => [
        ['type' => 'h', 'text' => 'Logging in'],
        ['type' => 'steps', 'items' => [
            'On the landing page click Clinic Personnel Login.',
            'Type your email and password. Use the eye icon to show or hide the password.',
            'Click Sign in. After 5 failed attempts you must wait a short while.',
            'You land on your first available page.',
        ]],
        ['type' => 'note', 'text' => 'Staff cannot reset their own password. If you forget it, ask the Director to reset it. Deactivated accounts cannot log in.'],
        ['type' => 'h', 'text' => 'Your privacy and security'],
        ['type' => 'list', 'items' => [
            'Each account only sees what its role needs. The menu shows only the pages you are allowed to use, and the Director can adjust the access of individual staff members.',
            'The connection between your browser and ACMS is encrypted.',
            'Health information is sensitive personal information under the Data Privacy Act. Never share your password, and always log out when you are done, especially on a shared computer.',
            'Outbreak analytics and outbreak alerts are visible to clinic staff only. Patients never see them.',
        ]],
    ],
];
