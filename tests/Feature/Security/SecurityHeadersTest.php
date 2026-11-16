<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_security_headers_and_a_csp_nonce_that_matches_the_inline_script(): void
    {
        $response = $this->get('/login')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertNull($response->headers->get('Strict-Transport-Security'), 'HSTS solo por HTTPS.');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-inline' 'nonce", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=]+)'/", $csp);

        preg_match("/'nonce-([^']+)'/", $csp, $m);
        $this->assertStringContainsString('<script nonce="'.$m[1].'">', (string) $response->getContent(), 'El script en línea lleva el mismo nonce.');

        // Nonce distinto en cada petición.
        $other = (string) $this->get('/login')->headers->get('Content-Security-Policy');
        $this->assertNotSame($csp, $other);
    }

    public function test_hsts_over_https_and_report_only_mode(): void
    {
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        config(['security.csp' => 'report-only']);
        $response = $this->get('/login');
        $this->assertNull($response->headers->get('Content-Security-Policy'));
        $this->assertNotNull($response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_appearance_cookie_only_accepts_known_values(): void
    {
        $html = (string) $this->withUnencryptedCookie('appearance', "dark';alert(1);'")->get('/login')->getContent();

        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringContainsString("const appearance = 'system';", $html);
    }
}
