<?php

return [
    'base_score' => 50,

    'weights' => [
        'avg_rating' => 10,
        'rating_baseline' => 3,
        'disputes_won' => 2,
        'disputes_lost' => -5,
        'reports_against' => -3,
    ],

    'min_score' => 0,
    'max_score' => 100,

    'gates' => [
        'escrow_revoked' => 20,
        'rank_penalty' => 40,
        'trusted_badge' => 70,
    ],
];
