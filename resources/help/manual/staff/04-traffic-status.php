<?php

// Source: User Manual section 3.3 ("Clinic traffic status").
return [
    'id' => 'traffic-status',
    'title' => 'Clinic Traffic Status',
    'permissions' => ['clinic_traffic_status', 'clinic_traffic_status_manage'],
    'blocks' => [
        ['type' => 'p', 'permissions' => ['clinic_traffic_status_manage'], 'text' => 'Use the traffic status card to set how busy your clinic is right now.'],
        ['type' => 'p', 'text' => 'Patients see the clinic traffic status on their Home page.'],
    ],
];
