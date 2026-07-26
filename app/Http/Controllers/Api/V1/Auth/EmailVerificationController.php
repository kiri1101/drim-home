<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Email-address confirmation. The verify endpoint is public because it is reached
 * by clicking a link in an inbox, where no bearer token is available — possession
 * of the signed link is itself the proof, since it was delivered to the address
 * being confirmed.
 */
class EmailVerificationController extends Controller
{
    /**
     * Confirm an address from the emailed link, then hand the user back to the SPA.
     *
     * Every failure path redirects with a status rather than returning JSON: this
     * URL is opened by a mail client, so a raw 403 body would be shown to a human.
     * The signature is validated here rather than by the `signed` middleware for
     * the same reason — the middleware aborts, and we want to redirect.
     */
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return $this->backToFrontend('invalid');
        }

        $user = User::find($id);

        // hash_equals: the comparison is against a value taken from the URL, so
        // it is attacker-influenced even though a valid signature is required first.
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

    /**
     * Re-send the link. Reachable without a verified address (that is the point),
     * so it sits outside the verified-email route group and carries the tighter
     * `throttle:sensitive` limit instead.
     */
    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'This email address is already confirmed.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Confirmation link sent.'], 202);
    }

    /**
     * The redirect target is built entirely from config — no request input reaches
     * it, so there is no open-redirect surface here.
     */
    private function backToFrontend(string $status): RedirectResponse
    {
        $base = rtrim((string) config('app.frontend_url', ''), '/');

        return redirect()->away("{$base}/auth/email-verified?status={$status}");
    }
}
