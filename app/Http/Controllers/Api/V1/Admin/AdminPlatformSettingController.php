<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AdminActionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePlatformSettingRequest;
use App\Http\Resources\V1\PlatformSettingResource;
use App\Models\PlatformSetting;
use App\Services\Admin\AdminAuditService;
use App\Services\Setting\PlatformSettingService;
use Illuminate\Http\JsonResponse;

class AdminPlatformSettingController extends Controller
{
    public function __construct(
        private AdminAuditService $audit,
        private PlatformSettingService $settings,
    ) {}

    /**
     * List every tunable setting with its effective value and override state.
     */
    public function index(): JsonResponse
    {
        $settings = PlatformSetting::query()->orderBy('key')->get();

        return response()->json([
            'data' => PlatformSettingResource::collection($settings),
        ]);
    }

    /**
     * Set or clear a setting's override. A null `value` reverts to the config
     * default. Busts the read cache and audits the before/after.
     */
    public function update(UpdatePlatformSettingRequest $request, PlatformSetting $platformSetting): JsonResponse
    {
        $input = $request->validated()['value'];
        $previous = $platformSetting->value;

        $platformSetting->value = $input === null
            ? null
            : $platformSetting->value_type->serialize($input);
        $platformSetting->save();

        $this->settings->flush();

        $this->audit->record(
            $request->user(),
            AdminActionType::SettingUpdated->value,
            $platformSetting,
            [
                'key' => $platformSetting->key,
                'from' => $previous,
                'to' => $platformSetting->value,
            ],
        );

        return response()->json([
            'data' => new PlatformSettingResource($platformSetting->fresh()),
            'message' => 'Platform setting updated.',
        ]);
    }
}
