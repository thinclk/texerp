<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    public function test_forwarded_scheme_and_client_address_from_the_proxy_are_used(): void
    {
        Route::get('/_proxy-probe', fn (Request $request) => [
            'secure' => $request->isSecure(),
            'ip' => $request->ip(),
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.2'])
            ->get('/_proxy-probe', [
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-For' => '203.0.113.7',
            ])
            ->assertExactJson(['secure' => true, 'ip' => '203.0.113.7']);
    }
}
