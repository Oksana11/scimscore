<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_home_page_sends_security_headers(): void
    {
        $this->withoutVite();

        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeaderMissing('X-Powered-By');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'/", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
    }

    public function test_csp_nonce_changes_per_request(): void
    {
        $this->withoutVite();

        $a = $this->get('/')->headers->get('Content-Security-Policy');
        $b = $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertNotSame($a, $b);
    }

    public function test_hsts_is_sent_only_over_https_when_enabled(): void
    {
        $this->withoutVite();
        config(['security.headers.hsts' => true]);

        $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        config(['security.headers.hsts_subdomains' => true]);
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_https_behind_cloudfront_is_detected_from_config(): void
    {
        $this->withoutVite();
        config(['security.headers.hsts' => true]);

        // Not trusted: forwarded headers are ignored.
        config(['security.trusted_proxies' => '']);
        $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('/')->assertHeaderMissing('Strict-Transport-Security');

        // Trusted (TRUSTED_PROXIES=*): CloudFront's header is honoured.
        config(['security.trusted_proxies' => '*']);
        $this->withHeaders(['CloudFront-Forwarded-Proto' => 'https'])->get('/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_site_isolation_and_no_js_readable_csrf_cookie(): void
    {
        $this->withoutVite();
        $res = $this->get('/');

        $res->assertHeader('Cross-Origin-Embedder-Policy', 'require-corp');
        $res->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $res->assertCookieMissing('XSRF-TOKEN');
    }
}
