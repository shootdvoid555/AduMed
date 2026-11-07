<?php

// Source: User Manual section 2.8. Only for employees and student assistants,
// the same rule as the portal's APE menu item (ResolvesPatient::patientProps).
return [
    'id' => 'ape-compliance',
    'title' => 'APE Compliance',
    'apeEligible' => true,
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'Click APE Compliance in the menu.',
            'The page lists the laboratory tests required for the current academic year. Employees normally need a complete blood count (CBC), chest X-ray, urinalysis and fecalysis. Student assistants normally need a CBC and a chest X-ray. The physician may add more tests.',
            'For each test, click the upload button and choose your result. Accepted files are PDF, JPG, JPEG and PNG, up to 10 MB each.',
            'Wait for the clinic to review your documents. Once every test is reviewed and accepted, the physician clears your APE for the year.',
        ]],
    ],
];
