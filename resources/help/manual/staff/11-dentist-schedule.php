<?php

// Source: User Manual sections 5.1 and 3.7.
return [
    'id' => 'dentist-schedule',
    'title' => 'Dentist Schedule',
    'permissions' => ['dentist_schedule'],
    'blocks' => [
        ['type' => 'p', 'text' => 'The Dentist Schedule works like the Physician Schedule, but shows Cleaning and Pasta appointments.'],
        ['type' => 'steps', 'items' => [
            'Click Dentist Schedule in the menu.',
            'The top shows This Month, Today and Pending totals. Use the monthly calendar to pick a day. Dots show days with appointments.',
            'Click an approved appointment to open that patient in the Odontogram.',
            'Use the status dropdown to mark it Done or Missed.',
        ]],
    ],
];
