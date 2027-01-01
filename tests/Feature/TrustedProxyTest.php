<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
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

    public function test_an_https_app_url_wins_when_the_proxy_reports_http(): void
    {
        config(['app.url' => 'https://tex.example.com']);
        (new AppServiceProvider($this->app))->boot();

        $this->withHeaders(['X-Forwarded-Proto' => 'http'])
            ->get('/login')
            ->assertOk()
            ->assertDontSee('action="http://', false);

        $this->assertStringStartsWith('https://', url('/'));
    }
}
