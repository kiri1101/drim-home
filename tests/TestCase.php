<?php

namespace Tests;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\PersonalAccessToken;

abstract class TestCase extends BaseTestCase
{
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->app['auth']->forgetGuards();

        if ($guard !== null || ! $user instanceof User || ! $user->hasRole('admin')) {
            return parent::actingAs($user, $guard);
        }

        $token = (new PersonalAccessToken)->forceFill(['two_factor_confirmed_at' => now()]);

        return parent::actingAs($user->withAccessToken($token), 'sanctum');
    }

    public function confirmedAdminToken(User $admin): string
    {
        $token = $admin->createToken('admin');
        $token->accessToken->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $token->plainTextToken;
    }
}
