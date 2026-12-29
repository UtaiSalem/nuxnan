<?php

return [
    'public_discovery' => [
        'per_minute' => env('PUBLIC_DISCOVERY_PER_MINUTE', 60),
    ],
    'course_donation' => [
        'enabled' => env('COURSE_DONATION_ENABLED', true),
    ],
];
