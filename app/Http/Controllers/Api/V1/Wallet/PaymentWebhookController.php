<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Wallet;

use App\Http\Controllers\Controller;
use App\Services\Wallet\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        $this->paymentService->handleWebhook($request->all());

        return response()->json(['status' => 'ok']);
    }
}
