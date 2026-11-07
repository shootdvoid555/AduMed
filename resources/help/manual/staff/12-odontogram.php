<?php

// Source: User Manual section 5.2.
return [
    'id' => 'odontogram',
    'title' => 'Odontogram',
    'permissions' => ['odontogram'],
    'blocks' => [
        ['type' => 'steps', 'items' => [
            'Click Odontogram in the menu.',
            'Search for the patient and select them. The chart stays locked until a patient is selected.',
            'Choose the category of work: Cleaning or Pasta. Changing the category resets the chart.',
            'On the chart of 32 teeth, click the tooth surfaces that were treated. On a small screen scroll sideways to see all teeth. For Pasta, only one tooth can be marked.',
            'Click save, check the number of marked surfaces in the summary and confirm. If the visit came from a booked appointment, the appointment is marked completed.',
        ]],
        ['type' => 'p', 'text' => 'Use the history panel on the side to see the patient\'s past dental records. A patient that is not yet in ACMS must first be registered by a Nurse or the Director.'],
    ],
];
