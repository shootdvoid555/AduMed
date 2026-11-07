<?php

// Source: User Manual section 3.4.
return [
    'id' => 'patient-registration',
    'title' => 'Patient Registration',
    'permissions' => ['register_patient'],
    'blocks' => [
        ['type' => 'p', 'text' => 'Open Clinical then Register Patient. Use this when a student or employee is not yet in ACMS.'],
        ['type' => 'steps', 'items' => [
            'Choose the patient type: Student or Employee.',
            'Type the ID number. Students use 9 digits and employees use 10 digits.',
            'Type the first name, last name, middle initial, suffix (if any), birthdate and email.',
            'Students: select the college and type the program, and tick athlete or student assistant if it applies (an athlete needs a sport and a student assistant needs a department). Employees: select the department.',
            'Click the register button. A banner confirms the registration and whether the activation email was sent.',
        ]],
        ['type' => 'h', 'text' => 'Register many patients from a file'],
        ['type' => 'steps', 'items' => [
            'Click the import option and download the CSV template for students or employees.',
            'Fill in the template and upload the file (CSV, up to 5 MB).',
            'Read the result: how many patients were created, how many were skipped (already registered) and any rows with errors. Fix the errors and upload again.',
        ]],
    ],
];
