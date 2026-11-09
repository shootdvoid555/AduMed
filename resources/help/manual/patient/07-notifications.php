<?php

// Source: User Manual section 2.7.
return [
    'id' => 'notifications',
    'title' => 'Notifications and Reschedule Offers',
    'blocks' => [
        ['type' => 'p', 'text' => 'Click Notifications in the menu to see updates about your appointments, such as approvals, rejections and reminders. Click a notice to mark it as read and open that appointment in Appointment History, or click Mark as read to clear it without leaving the page.'],
        ['type' => 'h', 'text' => 'Reschedule offers'],
        ['type' => 'p', 'text' => 'If the clinic cannot keep your slot, it may offer a new time instead:'],
        ['type' => 'steps', 'items' => [
            'Open your Home page. The reschedule offer appears as a highlighted card showing the new date and time.',
            'Click Accept to confirm the new time. Your appointment becomes Approved.',
            'Click Decline and confirm if the new time does not suit you. The appointment is cancelled and you can book again.',
        ]],
        ['type' => 'note', 'text' => 'A reschedule offer is held for a limited time (3 days by default). If you do not answer before it expires, the appointment is cancelled.'],
    ],
];
