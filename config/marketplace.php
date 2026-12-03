<?php

return [
    'image_analysis' => [
        'python_binary' => env('PYTHON_BINARY'),
        'timeout' => (int) env('IMAGE_ANALYSIS_TIMEOUT', 30),
        'phash_threshold' => env('PHASH_DISTANCE_THRESHOLD'),
    ],
    'search_history' => [
        'limit' => 15,
    ],
    'price_estimation' => [
        'minimum_comparables' => 5,
        'maximum_candidates' => 500,
        'windows' => [
            ['year_tolerance' => 1, 'mileage_percent' => 20, 'minimum_mileage_tolerance' => 15000],
            ['year_tolerance' => 2, 'mileage_percent' => 30, 'minimum_mileage_tolerance' => 30000],
        ],
    ],
];
