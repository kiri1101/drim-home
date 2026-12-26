<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Agreement;

use App\Enums\AgreementDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agreement\StoreAgreementsRequest;
use App\Http\Resources\V1\AgreementResource;
use App\Models\User;
use App\Services\Agreement\AgreementService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgreementController extends Controller
{
    public function __construct(
        private AgreementService $agreements,
    ) {}

    #[Endpoint(title: 'List the texts people agree to, with their current version')]
    public function documents(): JsonResponse
    {
        return response()->json([
            'data' => [
                'required' => $this->agreements->isRequired(),
                'documents' => array_map(fn (AgreementDocument $document): array => [
                    'name' => $document->value,
                    'version' => $document->version(),
                    'provisional' => $document->isProvisional(),
                ], AgreementDocument::cases()),
            ],
        ]);
    }

    #[Endpoint(title: 'Show what the signed-in person agreed to')]
    public function index(Request $request): JsonResponse
    {
        return $this->state($request->user());
    }

    #[Endpoint(title: 'Agree to the current texts')]
    public function store(StoreAgreementsRequest $request): JsonResponse
    {
        $this->agreements->record($request->user(), $request->validated('agreements'));

        return $this->state($request->user());
    }

    #[Endpoint(title: 'Take an agreement back')]
    public function destroy(Request $request, AgreementDocument $document): JsonResponse
    {
        abort_unless($document->canBeWithdrawn(), 404);

        $this->agreements->withdraw($request->user(), $document);

        return $this->state($request->user());
    }

    private function state(User $user): JsonResponse
    {
        return response()->json([
            'data' => [
                'needed' => $this->agreements->neededFrom($user),
                'agreements' => AgreementResource::collection($this->agreements->latest($user)->values()),
            ],
        ]);
    }
}
