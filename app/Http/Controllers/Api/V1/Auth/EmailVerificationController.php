<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    #[Endpoint(title: 'Confirm an email address from the emailed link')]
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return $this->backToFrontend('invalid');
        }

        $user = User::find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->backToFrontend('invalid');
        }

        if ($user->hasVerifiedEmail()) {
            return $this->backToFrontend('already-verified');
        }

        $user->markEmailAsVerified();

        event(new Verified($user));

        return $this->backToFrontend('success');
    }

    #[Endpoint(title: 'Resend the email confirmation link')]
    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'This email address is already confirmed.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Confirmation link sent.'], 202);
    }

    private function backToFrontend(string $status): RedirectResponse
    {
        $base = rtrim((string) config('app.frontend_url', ''), '/');

        return redirect()->away("{$base}/email-confirme?status={$status}");
    }
}
