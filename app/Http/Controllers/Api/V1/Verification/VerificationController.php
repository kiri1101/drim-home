<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Verification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Verification\ReviewVerificationRequest;
use App\Http\Requests\Verification\SubmitVerificationRequest;
use App\Http\Resources\V1\IdentityVerificationResource;
use App\Models\IdentityVerification;
use App\Services\Verification\VerificationService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VerificationController extends Controller
{
    public function __construct(
        private VerificationService $verificationService,
    ) {}

    #[Endpoint(title: 'Submit identity verification documents')]
    public function submit(SubmitVerificationRequest $request): JsonResponse
    {
        $verification = $this->verificationService->submit(
            $request->user(),
            $request->validated(),
            $request->ip(),
        );

        return response()->json([
            'data' => new IdentityVerificationResource($verification),
            'message' => 'Verification submitted successfully.',
        ], 201);
    }

    #[Endpoint(title: 'Get the current user\'s latest verification status')]
    public function status(Request $request): JsonResponse
    {
        $verification = $this->verificationService->getStatus($request->user());

        return response()->json([
            'data' => $verification ? new IdentityVerificationResource($verification) : null,
        ]);
    }

    #[Endpoint(title: 'List pending verifications (admin)')]
    public function pending(Request $request): JsonResponse
    {
        $verifications = $this->verificationService->listPending($request->query());

        return response()->json(
            IdentityVerificationResource::collection($verifications)->response()->getData(true),
        );
    }

    #[Endpoint(title: 'Show one verification, whatever its status (admin)')]
    public function show(IdentityVerification $verification): JsonResponse
    {
        return response()->json([
            'data' => new IdentityVerificationResource($this->verificationService->loadForReview($verification)),
        ]);
    }

    #[Endpoint(title: 'Approve or reject a verification (admin)')]
    public function review(ReviewVerificationRequest $request, IdentityVerification $verification): JsonResponse
    {
        $data = $request->validated();

        $verification = $data['decision'] === 'approve'
            ? $this->verificationService->approve($verification, $request->user(), $request->ip())
            : $this->verificationService->reject($verification, $request->user(), $data['rejection_reason'], $request->ip());

        return response()->json([
            'data' => new IdentityVerificationResource($verification),
            'message' => "Verification {$data['decision']}d.",
        ]);
    }

    #[Endpoint(title: 'Download verification document (admin)')]
    public function downloadDocument(Request $request, IdentityVerification $verification): StreamedResponse
    {
        return $this->sendFile($request, $verification, $verification->document_path, 'front');
    }

    #[Endpoint(title: 'Download the reverse of the document (admin)')]
    public function downloadDocumentBack(Request $request, IdentityVerification $verification): StreamedResponse
    {
        return $this->sendFile($request, $verification, $verification->document_back_path, 'back');
    }

    #[Endpoint(title: 'Download verification selfie (admin)')]
    public function downloadSelfie(Request $request, IdentityVerification $verification): StreamedResponse
    {
        return $this->sendFile($request, $verification, $verification->selfie_path, 'photo');
    }

    private function sendFile(Request $request, IdentityVerification $verification, ?string $path, string $file): StreamedResponse
    {
        $disk = Storage::disk(config('verification.disk'));

        abort_if($path === null || ! $disk->exists($path), 404);

        $this->verificationService->recordView($verification, $request->user(), $file, $request->ip());

        return $disk->download($path);
    }
}
