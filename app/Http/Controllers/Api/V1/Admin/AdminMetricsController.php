<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminMetricsService;
use Illuminate\Http\JsonResponse;

class AdminMetricsController extends Controller
{
    public function __construct(private AdminMetricsService $metrics) {}

    /**
     * Admin dashboard overview: a single aggregate snapshot of users, moderation
     * queues, subscriptions, grants, and revenue.
     */
    public function overview(): JsonResponse
    {
        return response()->json([
            'data' => $this->metrics->overview(),
        ]);
    }
}
