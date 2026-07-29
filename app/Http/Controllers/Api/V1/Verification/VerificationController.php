<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Verification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Verification\ReviewVerificationRequest;
use App\Http\Requests\Verification\SubmitVerificationRequest;
use App\Http\Resources\V1\IdentityVerificationResource;
use App\Models\IdentityVerification;
use App\Services\Verification\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VerificationController extends Controller
{
    public function __construct(
        private VerificationService $verificationService,
    ) {}

    /**
     * Submit identity verification documents.
     */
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

    /**
     * Get the current user's latest verification status.
     */
    public function status(Request $request): JsonResponse
    {
        $verification = $this->verificationService->getStatus($request->user());

        return response()->json([
            'data' => $verification ? new IdentityVerificationResource($verification) : null,
        ]);
    }

    /**
     * List pending verifications (admin).
     */
    public function pending(Request $request): JsonResponse
    {
        $verifications = $this->verificationService->listPending($request->query());

        return response()->json(
            IdentityVerificationResource::collection($verifications)->response()->getData(true),
        );
    }

    /**
     * Approve or reject a verification (admin).
     */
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

    /**
     * Download verification document (admin).
     */
    public function downloadDocument(IdentityVerification $verification): StreamedResponse
    {
        return Storage::disk(config('verification.disk'))->download($verification->document_path);
    }

    /**
     * Download the reverse of the document (admin).
     *
     * 404 rather than an error when absent: a passport has no reverse, so the
     * image legitimately does not exist for some verifications.
     */
    public function downloadDocumentBack(IdentityVerification $verification): StreamedResponse
    {
        abort_if($verification->document_back_path === null, 404);

        return Storage::disk(config('verification.disk'))->download($verification->document_back_path);
    }

    /**
     * Download verification selfie (admin).
     */
    public function downloadSelfie(IdentityVerification $verification): StreamedResponse
    {
        return Storage::disk(config('verification.disk'))->download($verification->selfie_path);
    }
}
