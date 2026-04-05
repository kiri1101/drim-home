<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Wallet;

use App\Http\Controllers\Controller;
use App\Services\Wallet\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private PaymentService $paymentService,
    ) {}

    /**
     * Handle CinetPay payment notification webhook.
     */
    public function handle(Request $request): JsonResponse
    {
        if (! $this->verifySignature($request)) {
            Log::warning('CinetPay webhook: invalid signature', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        $this->paymentService->handleWebhook($request->all());

        return response()->json(['status' => 'ok']);
    }

    /**
     * Verify the CinetPay webhook signature using HMAC-SHA256.
     */
    private function verifySignature(Request $request): bool
    {
        $secretKey = config('services.cinetpay.secret_key', '');

        if (empty($secretKey)) {
            Log::error('CinetPay webhook: secret_key not configured');

            return false;
        }

        $signature = $request->header('X-CinetPay-Signature');

        if (! $signature) {
            return false;
        }

        $payload = $request->getContent();
        $expected = hash_hmac('sha256', $payload, $secretKey);

        return hash_equals($expected, $signature);
    }
}
