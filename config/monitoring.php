<?php

declare(strict_types=1);

return [
    'slow_query_ms' => (int) env('SLOW_QUERY_THRESHOLD_MS', 250),
    'query_budget_ms' => (int) env('QUERY_BUDGET_MS', 1000),
];
