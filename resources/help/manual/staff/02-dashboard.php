<?php

// Source: User Manual sections 3.2 and 6.1.
return [
    'id' => 'dashboard',
    'title' => 'Dashboard',
    'permissions' => ['overview'],
    'blocks' => [
        ['type' => 'p', 'text' => 'The Dashboard shows outbreak analytics for the whole university. It is visible to clinic staff only.'],
        ['type' => 'steps', 'items' => [
            'Use the filter bar to choose the time window (3, 7, 14 or 30 days), shift it forward or backward, and filter by patient type, college or office, symptom, branch and source (online or walk-in). Filters apply as soon as you change them.',
            'Read the outbreak status strip at the top. It is quiet when there is nothing to report, amber when a warning needs review and red when an outbreak is flagged. Click Review to go straight to the warnings.',
            'Check the five tiles: Consultations Today, Cases, Active Outbreaks, Attack Rate Alert and Active Staff. Click a tile to see its details.',
            'Study the epidemic curve. Click a legend item to show one symptom alone, and click it again to show all. Click a point on a line to see the records for that day and symptom.',
            'Use Cases by affiliation to see which colleges or offices have the most cases. Click a row to drill down.',
            'Open Symptom clusters to review warnings. For each one, choose Confirm or Dismiss and add a note if useful. Use Undo to remove a decision.',
        ]],
        ['type' => 'note', 'text' => 'The attack rate alert uses the threshold set in System Settings. Records opened from the dashboard follow your access rights and are logged.'],
    ],
];
