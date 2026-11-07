<?php

// Source: User Manual section 2.6.
return [
    'id' => 'history',
    'title' => 'Appointment History',
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'Click Appointment History in the menu.',
            'Use the status filter to show all appointments or only one status.',
            'Rejected and rescheduled appointments show a Clinic remark explaining the reason.',
            'To cancel a pending appointment, click Cancel and confirm. A cancelled pending request is removed from your list.',
        ]],
        ['type' => 'table', 'head' => ['Status', 'What it means'], 'rows' => [
            ['Pending', 'Your request was received and is waiting for clinic staff. You can still cancel it.'],
            ['Approved', 'The clinic confirmed your appointment. Come at the scheduled time. A reminder email is sent the day before.'],
            ['Rejected', 'The clinic could not accept the request. Read the clinic remark and book another slot.'],
            ['Rescheduled', 'The clinic proposed a new time. Accept or decline it on your Home page.'],
            ['Cancelled', 'The appointment was cancelled, or a reschedule offer was declined or expired.'],
            ['Completed', 'The visit took place and was recorded by clinic staff.'],
            ['Missed', 'An approved appointment was not attended. ACMS marks it as missed about 30 minutes after the scheduled time.'],
        ]],
    ],
];
