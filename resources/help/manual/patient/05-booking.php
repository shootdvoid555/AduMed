<?php

// Source: User Manual section 2.5.
return [
    'id' => 'booking',
    'title' => 'Booking an Appointment',
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'Click Book Appointment in the menu.',
            'Choose the type of visit: General (medical consultation), Cleaning or Pasta (dental).',
            'Choose the clinic branch. A branch that does not offer the selected service is disabled.',
            'Pick a date on the calendar. Clinic visits are available Monday to Friday, for dates that are not in the past and not more than 8 weeks ahead.',
            'Pick a time. The usual time slots are 9:00 AM, 11:00 AM, 1:00 PM and 3:00 PM. Only slots the clinic has opened and that nobody else has taken can be chosen.',
            'Check the Appointed Schedule summary, then click Submit.',
        ]],
        ['type' => 'p', 'text' => 'Your request is now Pending. Clinic staff review it and you are notified of the result. Keep these rules in mind:'],
        ['type' => 'list', 'items' => [
            'You can have at most 2 pending General appointments at the same time.',
            'Cleaning and Pasta share one allowance per semester. Semesters run from January to June and from July to December. A visit that was completed or missed still uses up the allowance.',
            'Booking is limited to a few attempts per minute. If you see a message about too many attempts, wait a minute and try again.',
        ]],
    ],
];
