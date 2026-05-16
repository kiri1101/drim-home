<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payment;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private PaymentService $paymentService,
    ) {}

    /**
     * Handle a CinetPay payment notification. Signature is verified against
     * the shared secret before the payload is touched; an invalid signature
     * is silently rejected (no detail leaked to potential attackers).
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

    private function verifySignature(Request $request): bool
    {
        $secretKey = (string) config('services.cinetpay.secret_key', '');

        if ($secretKey === '') {
            Log::error('CinetPay webhook: secret_key not configured');

            return false;
        }

        $signature = $request->header('X-CinetPay-Signature');

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secretKey);

        return hash_equals($expected, $signature);
    }
}
