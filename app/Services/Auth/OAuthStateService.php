<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\Auth\InvalidOAuthStateException;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class OAuthStateService
{
    private const VERSION = 1;

    public function issue(): array
    {
        $codeVerifier = $this->generateCodeVerifier();
        $codeChallenge = $this->codeChallengeFromVerifier($codeVerifier);

        $payload = [
            'v' => self::VERSION,
            'n' => bin2hex(random_bytes(16)),
            'e' => time() + (int) config('auth.oauth_state_ttl', 600),
            'cv' => $codeVerifier,
        ];

        $body = $this->base64UrlEncode((string) json_encode($payload));
        $signature = $this->base64UrlEncode($this->sign($body));

        return [
            'state' => $body.'.'.$signature,
            'code_verifier' => $codeVerifier,
            'code_challenge' => $codeChallenge,
        ];
    }

    public function consume(string $state): string
    {
        $segments = explode('.', $state, 2);

        if (count($segments) !== 2) {
            throw new InvalidOAuthStateException('Malformed OAuth state.');
        }

        [$body, $signature] = $segments;

        $expected = $this->base64UrlEncode($this->sign($body));

        if (! hash_equals($expected, $signature)) {
            throw new InvalidOAuthStateException('OAuth state signature mismatch.');
        }

        $payload = json_decode($this->base64UrlDecode($body), true);

        if (! is_array($payload)
            || ($payload['v'] ?? null) !== self::VERSION
            || ! isset($payload['n'], $payload['e'], $payload['cv'])
            || ! is_string($payload['n']) || ! is_string($payload['cv'])
            || ! is_int($payload['e'])
        ) {
            throw new InvalidOAuthStateException('Malformed OAuth state payload.');
        }

        if ($payload['e'] < time()) {
            throw new InvalidOAuthStateException('OAuth state has expired.');
        }

        $cacheKey = 'oauth.state.consumed.'.$payload['n'];
        if (! Cache::add($cacheKey, true, max(1, $payload['e'] - time()))) {
            throw new InvalidOAuthStateException('OAuth state already used.');
        }

        return $payload['cv'];
    }

    private function generateCodeVerifier(): string
    {
        return $this->base64UrlEncode(random_bytes(64));
    }

    private function codeChallengeFromVerifier(string $verifier): string
    {
        return $this->base64UrlEncode(hash('sha256', $verifier, true));
    }

    private function sign(string $body): string
    {
        $key = (string) config('app.key');

        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7));
        }

        if ($key === '' || $key === false) {
            throw new RuntimeException('APP_KEY is not configured; cannot sign OAuth state.');
        }

        return hash_hmac('sha256', $body, $key, true);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $padded = str_pad($data, strlen($data) + (4 - strlen($data) % 4) % 4, '=');

        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);

        if ($decoded === false) {
            throw new RuntimeException('Malformed base64url segment.');
        }

        return $decoded;
    }
}
