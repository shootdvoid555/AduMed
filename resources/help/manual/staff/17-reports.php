<?php

// Source: User Manual section 7. The section's "Export is not available yet"
// note is left out: export (PDF and Excel) ships in the app, which is what
// the FAQ in section 8.2 says too.
return [
    'id' => 'reports',
    'title' => 'Reports',
    'permissions' => ['reports'],
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'Click Reports. The Reports Center lists all reports. Use the category buttons or the search box, then click a report. You can also switch reports from the dropdown on the report page.',
            'Choose the date range. Academic mode uses School Year, Semester and Grading Period. Calendar mode uses Daily, Weekly, Monthly or Custom dates.',
            'Choose a clinic branch if needed, and any report specific filter.',
            'Click Run Report. Nothing is shown until you click this button.',
            'Click Print to print the report or save it as PDF. The printed page carries the ACMS header and spaces for the preparer and the Clinic Director\'s signature.',
        ]],
        ['type' => 'table', 'head' => ['Report', 'What it shows'], 'rows' => [
            ['Disease and Symptom Case Count', 'How illnesses rise and fall over the chosen period.'],
            ['Outbreak Monitoring', 'Outbreak warnings and their status.'],
            ['Patient Demographics', 'Who is visiting the clinic.'],
            ['Foot Traffic', 'How many patients visit and when.'],
            ['Provider Utilization', 'How booked physicians and dentists are.'],
            ['Dispensation Summary', 'Medicines and supplies given out. Can be filtered by category.'],
            ['Inventory Status', 'Current stock. Can be filtered by category and stock status.'],
            ['Expiring Medicines', 'Items that expire within 3, 6 or 12 months.'],
            ['APE Compliance', 'Clearance status by academic year, college and status.'],
        ]],
    ],
];
