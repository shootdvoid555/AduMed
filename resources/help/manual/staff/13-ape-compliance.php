<?php

// Source: User Manual section 4.4.
return [
    'id' => 'ape-compliance',
    'title' => 'APE Compliance',
    'permissions' => ['ape_compliance'],
    'blocks' => [
        ['type' => 'p', 'text' => 'Open APE Compliance to review the Annual Physical Examination of employees and student assistants.'],
        ['type' => 'steps', 'items' => [
            'Choose the Employee or Student Assistant tab. Use the search box or the status buttons (All, Not started, Pending, Cleared).',
            'Click a person to open their record. It lists each required test with the document they uploaded.',
            'Open each document, then mark the test as reviewed.',
            'Add a test if more is required, and type your remarks.',
            'When every test has a reviewed document, click the Clear button to clear the person for the academic year.',
        ]],
    ],
];
