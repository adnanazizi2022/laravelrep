<?php

return [
    'minimum_marriage_age' => (int) env('PROFILE_MINIMUM_MARRIAGE_AGE', 18),
    'photos' => [
        'max_per_user' => (int) env('PROFILE_MAX_PHOTOS', 5),
        'max_size_kilobytes' => 5120,
        'max_dimension' => 6000,
        'max_pixels' => 16000000,
        'normalized_max_dimension' => 2400,
    ],
];
