<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\Cache;

/**
 * Self-hosted proof-of-work captcha (ALTCHA widget, protocol v2, SHA-256).
 * No third-party service: the server issues a signed challenge, the browser spends ~1 s of
 * CPU finding the counter, the server checks the work, the signature, the expiry and that
 * the challenge is used only once.
 *
 * Derived key = SHA-256(salt ‖ nonce ‖ uint32_be(counter)); the challenge publishes the first
 * 16 bytes of the key for a secret random counter, so finding it takes `counter` hashes.
 */
final class Altcha
{
    private const ALGORITHM = 'SHA-256';

    private const KEY_LENGTH = 32;

    private const PARAMETER_KEYS = ['algorithm', 'cost', 'expiresAt', 'keyLength', 'keyPrefix', 'nonce', 'salt'];

    /**
     * @return array{parameters: array<string, int|string>, signature: string}
     */
    public static function challenge(): array
    {
        $max = max(2, (int) config('scim.altcha.max_counter', 60000));
        $counter = random_int(intdiv($max, 2), $max);
        $salt = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));

        $parameters = [
            'algorithm' => self::ALGORITHM,
            'cost' => 1,
            'expiresAt' => now()->getTimestamp() + (int) config('scim.altcha.ttl', 600),
            'keyLength' => self::KEY_LENGTH,
            'keyPrefix' => substr(self::derive($salt, $nonce, $counter), 0, self::KEY_LENGTH),
            'nonce' => $nonce,
            'salt' => $salt,
        ];

        return ['parameters' => $parameters, 'signature' => self::sign($parameters)];
    }

    /**
     * Checks the base64 payload posted by the widget. A valid payload is accepted once.
     */
    public static function verify(mixed $payload): bool
    {
        if (! is_string($payload) || $payload === '' || strlen($payload) > 4096) {
            return false;
        }
        $data = json_decode((string) base64_decode($payload, true), true);
        $p = $data['challenge']['parameters'] ?? null;
        $signature = $data['challenge']['signature'] ?? null;
        $counter = $data['solution']['counter'] ?? null;
        $key = $data['solution']['derivedKey'] ?? null;

        if (! is_array($p) || ! is_string($signature) || ! is_int($counter) || ! is_string($key)) {
            return false;
        }
        ksort($p);
        if (array_keys($p) !== self::PARAMETER_KEYS || ! hash_equals(self::sign($p), $signature)) {
            return false; // not issued by us, or altered
        }
        if ($p['expiresAt'] < now()->getTimestamp() || $counter < 0 || $counter > 0xFFFFFFFF) {
            return false;
        }

        $derived = self::derive($p['salt'], $p['nonce'], $counter);
        if (! hash_equals($derived, strtolower($key)) || ! str_starts_with($derived, $p['keyPrefix'])) {
            return false;
        }

        // One use per challenge (until it expires anyway).
        return Cache::add('altcha:used:'.$p['nonce'], true, max(1, $p['expiresAt'] - now()->getTimestamp()));
    }

    private static function derive(string $saltHex, string $nonceHex, int $counter): string
    {
        return hash('sha256', hex2bin($saltHex).hex2bin($nonceHex).pack('N', $counter));
    }

    /**
     * @param  array<string, int|string>  $parameters
     */
    private static function sign(array $parameters): string
    {
        ksort($parameters);

        return hash_hmac('sha256', json_encode($parameters, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), self::secret());
    }

    private static function secret(): string
    {
        return hash_hmac('sha256', 'altcha-challenge-v1', (string) config('app.key'));
    }
}
