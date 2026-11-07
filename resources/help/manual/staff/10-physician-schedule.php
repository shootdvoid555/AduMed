<?php

// Source: User Manual sections 4.2 and 3.7.
return [
    'id' => 'physician-schedule',
    'title' => 'Physician Schedule',
    'permissions' => ['physician_schedule'],
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'Click Physician Schedule in the menu.',
            'The top shows This Month, Today and Pending totals. Use the monthly calendar to pick a day. Dots show days with appointments.',
            'The day panel lists the four time slots. Click an approved appointment to open that patient in Clinical Triage.',
            'To record the outcome, use the status dropdown on the card: Approved, Done or Missed, then confirm.',
        ]],
    ],
];
