<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
    }

    public function test_pages_carry_a_content_security_policy_that_blocks_foreign_and_inline_scripts(): void
    {
        $policy = (string) $this->get('/login')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self'", $policy);
        $this->assertStringNotContainsString("'unsafe-inline' 'unsafe-eval'", $policy);
        $this->assertStringNotContainsString('script-src \'self\' \'unsafe-inline\'', $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
    }

    /** Marketplace tools run in a sandboxed frame; this directive is what stops one from navigating itself to another site. */
    public function test_frames_may_only_navigate_to_this_site(): void
    {
        $policy = (string) $this->get('/login')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("frame-src 'self' blob:", $policy);
    }

    public function test_the_oauth_consent_screen_is_left_out_of_the_strict_policy(): void
    {
        $policy = (string) $this->get('/oauth/authorize')->headers->get('Content-Security-Policy');

        $this->assertStringNotContainsString("script-src 'self'", $policy);
    }
}
