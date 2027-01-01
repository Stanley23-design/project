<?php

return [
    // Kept off until the migration, compatibility checks and rollout are complete.
    'custom_units' => env('CUSTOM_UNITS_ENABLED', false),
    'payment_correction' => env('PAYMENT_CORRECTION_ENABLED', false),
];
