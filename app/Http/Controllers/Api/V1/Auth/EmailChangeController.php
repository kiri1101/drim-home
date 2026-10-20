<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangeEmailRequest;
use App\Models\User;
use App\Services\Auth\EmailChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Changing the address an account signs in with.
 *
 * The confirm and cancel endpoints are public for the same reason as email
 * verification: they are opened from an inbox, and the temporary signature is the
 * credential. Both redirect to the SPA rather than returning JSON.
 */
class EmailChangeController extends Controller
{
    public function __construct(private EmailChangeService $emailChange) {}

    /**
     * Stage a change. Deliberately reachable without a confirmed address, so a
     * user who mistyped their email at registration can correct it — gating this
     * behind `verified.email` would strand them permanently.
     */
    public function request(ChangeEmailRequest $request): JsonResponse
    {
        $this->emailChange->request($request->user(), $request->validated('email'));

        return response()->json([
            'message' => 'Confirmation sent to the new address. Your account keeps its current address until you confirm.',
        ], 202);
    }

    public function confirm(Request $request, string $id, string $hash): RedirectResponse
    {
        return $this->resolve($request, $id, fn (User $user): string => $this->emailChange->confirm($user, $hash));
    }

    public function cancel(Request $request, string $id, string $hash): RedirectResponse
    {
        return $this->resolve($request, $id, fn (User $user): string => $this->emailChange->cancel($user, $hash));
    }

    /**
     * @param  callable(User): string  $action
     */
    private function resolve(Request $request, string $id, callable $action): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return $this->backToFrontend('invalid');
        }

        $user = User::find($id);

        if ($user === null) {
            return $this->backToFrontend('invalid');
        }

        return $this->backToFrontend($action($user));
    }

    /** The client's French page for the change's outcome (#223). */
    private function backToFrontend(string $status): RedirectResponse
    {
        $base = rtrim((string) config('app.frontend_url', ''), '/');

        return redirect()->away("{$base}/email-modifie?status={$status}");
    }
}
