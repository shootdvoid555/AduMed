<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reschedule offers
    |--------------------------------------------------------------------------
    |
    | When staff move an appointment they name a specific replacement slot and
    | the patient accepts or declines it. The offered slot is held for nobody
    | else in the meantime, so it cannot be left open forever — an unanswered
    | offer lapses after this many days and the slot returns to the pool.
    |
    */

    'reschedule_offer_days' => (int) env('CLINIC_RESCHEDULE_OFFER_DAYS', 3),

    /*
    | The bookable times of day. Mirrored in the patient booking UI; keep the
    | two in step if this ever changes.
    */

    'slots' => ['09:00', '11:00', '13:00', '15:00'],

    /*
    |--------------------------------------------------------------------------
    | Patient booking limits
    |--------------------------------------------------------------------------
    |
    | How many days ahead a patient may book (the last bookable day is today
    | plus this many days), and how many pending General appointments one
    | patient may hold at once. Both are enforced server-side on booking; the
    | horizon is also passed to the booking page so it never offers a day the
    | server would refuse.
    |
    */

    'booking_horizon_days' => 56,

    'max_pending_general_appointments' => 2,

];
