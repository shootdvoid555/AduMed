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

];
