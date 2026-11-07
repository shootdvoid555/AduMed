<?php

// Source: User Manual sections 2.2, 2.3 and 2.11.
return [
    'id' => 'logging-in',
    'title' => 'Logging In and Out',
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'On the landing page click Book an Appointment to open the Patient Login page.',
            'Type your ID number. Students use their 9 digit student number. Employees use their 10 digit employee number.',
            'Type your password. Use the eye icon to show or hide it.',
            'Click Sign in. After 5 failed attempts you must wait a short while before trying again.',
        ]],
        ['type' => 'h', 'text' => 'Accepting the Data Privacy Policy'],
        ['type' => 'p', 'text' => 'When the clinic updates its Data Privacy Policy, ACMS asks you to accept it before you can continue.'],
        ['type' => 'steps', 'items' => [
            'Click Read the Data Privacy Policy to read the policy in a new tab.',
            'Tick the checkbox to confirm you accept it.',
            'Click Continue. If you do not agree, click Log out.',
        ]],
        ['type' => 'h', 'text' => 'Logging out'],
        ['type' => 'p', 'text' => 'When you are done, open the menu at the top of the page and click Log out.'],
    ],
];
