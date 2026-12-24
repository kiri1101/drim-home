<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePlatformSettingRequest;
use App\Http\Resources\V1\PlatformSettingResource;
use App\Models\PlatformSetting;
use App\Services\Audit\AuditService;
use App\Services\Setting\PlatformSettingService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class AdminPlatformSettingController extends Controller
{
    public function __construct(
        private AuditService $audit,
        private PlatformSettingService $settings,
    ) {}

    #[Endpoint(title: 'List every tunable setting with its effective value and override state')]
    public function index(): JsonResponse
    {
        $settings = PlatformSetting::query()->orderBy('key')->get();

        return response()->json([
            'data' => PlatformSettingResource::collection($settings),
        ]);
    }

    #[Endpoint(title: 'Set or clear a setting\'s override')]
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
            AuditAction::SettingUpdated->value,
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
