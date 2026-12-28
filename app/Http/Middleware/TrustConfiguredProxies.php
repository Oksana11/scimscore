<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Trusted proxies from config('security.trusted_proxies') (TRUSTED_PROXIES), read per request.
 * Reading env() in bootstrap/app.php does not work in production: with a cached config
 * (php artisan optimize) .env is not loaded, so the list was always empty, HTTPS behind
 * CloudFront was not detected and HSTS was never sent.
 */
class TrustConfiguredProxies extends TrustProxies
{
    /**
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $list = array_values(array_filter(array_map('trim', explode(',', (string) config('security.trusted_proxies', '')))));

        if ($list === []) {
            return null;
        }

        // "*" = trust the direct peer (CloudFront; port 80 is open to CloudFront only).
        return $list === ['*'] ? '*' : $list;
    }
}
