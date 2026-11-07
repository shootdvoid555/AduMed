<?php

// Source: User Manual section 2.1.
return [
    'id' => 'activation',
    'title' => 'Activating Your Account',
    'blocks' => [
        ['type' => 'p', 'text' => 'The clinic registers you first. You then receive an activation email, and you must activate your account before you can log in.'],
        ['type' => 'steps', 'items' => [
            'Open the activation email sent to the email address you gave the clinic.',
            'Click the activation link. The link works only once and stays valid for 7 days.',
            'Check your details: first name, last name, middle initial, suffix, birthdate and email.',
            'Students select their college and program and indicate if they are an athlete or a student assistant. Employees select their department.',
            'Create a password of at least 8 characters and type it again to confirm.',
            'Tick the box confirming that your details are correct, then submit. You are signed in and taken to your Home page.',
        ]],
        ['type' => 'note', 'text' => 'If the link has expired or was already used, ask the clinic staff to send you a new activation link.'],
    ],
];
