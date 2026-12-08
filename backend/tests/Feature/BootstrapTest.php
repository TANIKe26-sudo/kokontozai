<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class BootstrapTest extends TestCase
{
    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_health_endpoint_rejects_post(): void
    {
        $this->postJson('/api/health')->assertStatus(405);
    }

    public function test_application_key_can_encrypt_and_decrypt(): void
    {
        $encrypted = Crypt::encryptString('bootstrap-check');

        $this->assertNotSame('bootstrap-check', $encrypted);
        $this->assertSame('bootstrap-check', Crypt::decryptString($encrypted));
    }

    public function test_frontend_can_send_credentialed_requests(): void
    {
        $this->withHeaders([
            'Origin' => config('cors.allowed_origins')[0],
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type,x-csrf-token',
        ])->options('/api/health')
            ->assertSuccessful()
            ->assertHeader('Access-Control-Allow-Origin', config('cors.allowed_origins')[0])
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }
}
