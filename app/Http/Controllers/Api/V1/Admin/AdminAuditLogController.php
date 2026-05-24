<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAuditLogsRequest;
use App\Http\Resources\V1\AdminAuditLogResource;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminAuditLogController extends Controller
{
    /**
     * Admin: the mutating-action audit trail, newest first. Optional filters by
     * action slug and by the acting admin's uuid.
     */
    public function index(ListAuditLogsRequest $request): JsonResponse
    {
        $perPage = (int) $request->validated('per_page', 15);

        $logs = AdminAuditLog::query()
            ->with(['admin', 'target'])
            ->when($request->validated('action'), fn ($query, $action) => $query->where('action', $action))
            ->when(
                $request->validated('admin_uuid'),
                fn ($query, $uuid) => $query->where('admin_id', User::query()->where('uuid', $uuid)->value('id')),
            )
            ->latest()
            ->paginate($perPage);

        return response()->json(
            AdminAuditLogResource::collection($logs)->response()->getData(true),
        );
    }
}
