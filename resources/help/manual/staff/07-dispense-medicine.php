<?php

// Source: User Manual section 3.5 ("Dispense medicine").
return [
    'id' => 'dispense-medicine',
    'title' => 'Dispense Medicine',
    'permissions' => ['dispensing', 'consultation_dispensing'],
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'Select the patient in Clinical Triage, then open the Dispense Medicine tab.',
            'Search for the medicine or supply. Stock is colored: green for more than 10, amber for 1 to 10 and red for none.',
            'Set the quantity with the plus and minus buttons and add a note if needed.',
            'Review the list and click confirm. This cannot be undone. Stock is taken from the batch that expires first.',
        ]],
        ['type' => 'see', 'section' => 'clinical-triage', 'text' => 'Clinical Triage'],
    ],
];
