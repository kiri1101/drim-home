<?php

return [
    'base_score' => 50,

    'weights' => [
        'avg_rating' => 10,
        'rating_baseline' => 3,
        'disputes_won' => 2,
        'disputes_lost' => -5,
        'reports_against' => -3,
        // Phase 9.1 — penalty per registered no-show. Lighter than
        // disputes_lost because a single no-show is forgivable, but it
        // compounds quickly across repeat offenders.
        'no_show' => -4,
    ],

    'min_score' => 0,
    'max_score' => 100,

    'gates' => [
        'rank_penalty' => 40,
        'trusted_badge' => 70,
    ],
];
