<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Daily Closing Timezone
    |--------------------------------------------------------------------------
    |
    | Daily input boundaries are calculated in the business's local timezone,
    | independently from Laravel's storage timezone.
    |
    */
    'timezone' => env('CLOSING_TIMEZONE', 'Asia/Makassar'),
];
