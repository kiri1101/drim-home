<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Query monitoring (#229)
|--------------------------------------------------------------------------
|
| What the `slow-queries` log channel records, in milliseconds. A single
| query over `slow_query_ms` is logged on its own. A request, command or job
| whose queries add up past `query_budget_ms` is logged once, with how many
| queries it took to get there.
|
| 250 ms for one query is slow for anything a user waits on. A second of
| database time per request is where a page starts to feel broken on a
| mobile connection that already spent its own second getting there.
|
*/

return [
    'slow_query_ms' => (int) env('SLOW_QUERY_THRESHOLD_MS', 250),
    'query_budget_ms' => (int) env('QUERY_BUDGET_MS', 1000),
];
