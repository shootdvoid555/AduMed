<?php

// Source: User Manual sections 3.3 and 6.4 (branch switching).
return [
    'id' => 'master-schedule',
    'title' => 'Clinic Master Schedule',
    'permissions' => ['clinic_master_schedule'],
    'blocks' => [
        ['type' => 'p', 'text' => 'This page is where you handle appointment requests for your branch. The top of the page shows four summary cards: Pending, Upcoming, Rejected today and Approved. The page refreshes by itself every few seconds.'],
        ['type' => 'h', 'text' => 'Handle a pending request'],
        ['type' => 'p', 'text' => 'Pending requests appear in the side panel in the order they arrived. For each request choose one action:'],
        ['type' => 'list', 'items' => [
            'Approve: confirms the appointment. The patient is notified.',
            'Reschedule: choose another open slot and type a remark. The patient receives an offer and must accept it.',
            'Reject: type the reason (required). The patient sees it as a clinic remark.',
        ]],
        ['type' => 'h', 'text' => 'Open or close time slots'],
        ['type' => 'steps', 'items' => [
            'Click Manage Availability.',
            'In the weekly grid (Monday to Friday, four time slots per day), click the slots you want to open or close. Use Prev, This Week and Next to change the week.',
            'Click Save. If you close slots that already have pending requests, ACMS shows how many requests are affected and asks for a remark. Those pending requests are rejected and the patients are notified.',
        ]],
        ['type' => 'note', 'text' => 'Patients can only book slots that you have opened. Approved appointments are not changed when you close a slot, so handle those yourself.'],
        ['type' => 'p', 'permissions' => ['clinic_master_schedule_branch_filter'], 'text' => 'You can switch between branches on the Clinic Master Schedule.'],
    ],
];
