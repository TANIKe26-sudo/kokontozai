<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: 最小の起動基盤と暗号化。HTTP共通契約はHttpFoundationTestに集約済み。
 * 入力→呼出し→期待: GET /api/health → 200とstatus=ok。POST同URL → 405。
 * 入力→呼出し→期待: 'bootstrap-check' → Crypt::encryptString/decryptString → 暗号文は元と異なり復号結果は一致。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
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

    public function test_health_checks_do_not_start_a_session(): void
    {
        foreach (['/api/health', '/up'] as $path) {
            $response = $this->get($path);

            $response->assertOk()->assertHeaderMissing('Set-Cookie');
            $this->assertFalse($response->baseRequest->hasSession(), $path);
        }
    }

    public function test_application_key_can_encrypt_and_decrypt(): void
    {
        $encrypted = Crypt::encryptString('bootstrap-check');

        $this->assertNotSame('bootstrap-check', $encrypted);
        $this->assertSame('bootstrap-check', Crypt::decryptString($encrypted));
    }
}
