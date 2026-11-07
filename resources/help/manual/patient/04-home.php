<?php

// Source: User Manual section 2.4.
return [
    'id' => 'home',
    'title' => 'Your Home Page',
    'blocks' => [
        ['type' => 'p', 'text' => 'Home is the first page you see after logging in. It shows:'],
        ['type' => 'list', 'items' => [
            'A greeting and your next appointment, with a countdown and its status.',
            'Any other scheduled appointments.',
            'A reschedule offer card, if the clinic proposed a new time.',
            'The current clinic traffic of each branch, which updates by itself every few seconds so you can pick a quieter time to visit.',
            'Notes from your clinic, such as medicines given at your last visit, and your most recent updates.',
        ]],
        ['type' => 'p', 'text' => 'The menu on the left (or the menu button on a phone) has: Home, Book Appointment, Appointment History, Notifications, APE Compliance (only if it applies to you) and Account.'],
        ['type' => 'see', 'section' => 'notifications', 'text' => 'Notifications and Reschedule Offers'],
    ],
];
