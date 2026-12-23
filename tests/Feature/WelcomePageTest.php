<?php

namespace Tests\Feature;

use Tests\TestCase;

class WelcomePageTest extends TestCase
{
    public function test_welcome_page_shows_application_identity(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Tex')
            ->assertSee('Bluetex Private Limited')
            ->assertSee(config('tex.version'));
    }

    public function test_welcome_page_hides_diagnostics_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Laravel')
            ->assertDontSee(PHP_VERSION);
    }

    public function test_health_check_endpoint_responds(): void
    {
        $this->get('/up')->assertOk();
    }
}
