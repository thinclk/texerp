<?php

namespace Tests\Feature;

use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    public function test_urls_are_https_when_the_proxy_terminated_tls(): void
    {
        $this->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443'])
            ->get('/login')
            ->assertOk()
            ->assertSee('action="https://', false)
            ->assertDontSee('action="http://', false);
    }
}
