<?php

namespace Tests\Foundation;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\InteractsWithApiSession;
use Tests\Support\RegistersFoundationRoutes;

/** 作成: 2026-12-09 / G08。実CSRF照合と認証・検証・認可エラーの共通HTTP契約を検証。 */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: APIの認証・CSRF・CORS・JSON例外・no-store。旧HttpBootstrapTestの独自検証をここへ統合。
 * DataProvider requestsの引数: csrf=missing/wrong/valid、body=POST入力、status=期待HTTPコード。
 * 呼出し: createUser→actingAsApiUser→GET /api/csrf-token→POST /api/_foundation/submit。EnforceCsrfで照合を省略しない。
 * 期待: CSRF欠落/不一致419、正常200、不正入力422、認可失敗403。全応答がJSON・no-store・許可Origin付き。
 * その他の入力: 未認証GET、許可/不許可OriginのOPTIONS/GET → 未認証403、プリフライトは認証前に応答、許可外Originを反射しない。
 * 入力: 試験限定ルートで予期しない例外/存在しないURI → 500/404のJSON、内部診断情報を隠しno-store。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class HttpFoundationTest extends DatabaseTestCase
{
    use CreatesTestData, InteractsWithApiSession, RegistersFoundationRoutes;

    #[DataProvider('requests')]
    public function test_csrf_and_error_responses(string $csrf, array $body, int $status): void
    {
        $this->registerFoundationRoutes();
        $this->actingAsApiUser($this->createUser());
        $token = $this->get('/api/csrf-token')->assertOk()->json('csrf_token');
        $headers = ['Accept' => 'text/html', 'Origin' => config('cors.allowed_origins')[0]];
        if ($csrf !== 'missing') {
            $headers['X-CSRF-TOKEN'] = $csrf === 'valid' ? $token : 'incorrect';
        }
        $response = $this->withHeaders($headers)->post('/api/_foundation/submit', $body);
        $response->assertStatus($status)->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Access-Control-Allow-Origin', config('cors.allowed_origins')[0]);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        if ($status === 200) {
            $response->assertExactJson(['success' => true]);
        } elseif ($status === 422) {
            $response->assertJsonValidationErrors('content');
        }
    }

    public static function requests(): array
    {
        return [
            'missing csrf' => ['missing', ['content' => 'ok'], 419],
            'wrong csrf' => ['wrong', ['content' => 'ok'], 419],
            'valid csrf' => ['valid', ['content' => 'ok'], 200],
            'validation' => ['valid', [], 422],
            'authorization' => ['valid', ['content' => 'forbidden'], 403],
        ];
    }

    public function test_guest_cannot_get_csrf_token_and_disallowed_preflight_is_not_granted(): void
    {
        $guest = $this->withHeaders(['Accept' => 'text/html', 'Origin' => config('cors.allowed_origins')[0]])->get('/api/csrf-token');
        $guest->assertForbidden()->assertExactJson(['message' => 'Forbidden'])
            ->assertHeader('Access-Control-Allow-Origin', config('cors.allowed_origins')[0]);
        $this->assertTrue($guest->headers->hasCacheControlDirective('no-store'));
        $response = $this->withHeaders(['Origin' => 'https://untrusted.example', 'Access-Control-Request-Method' => 'POST'])
            ->options('/api/home/sync');
        $this->assertNotSame('https://untrusted.example', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_csrf_response_matches_the_current_session(): void
    {
        $this->actingAsApiUser($this->createUser());
        $expected = $this->app['session']->driver()->token();
        $response = $this->get('/api/csrf-token')->assertOk()->assertExactJson(['csrf_token' => $expected]);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_allowed_preflight_precedes_authentication(): void
    {
        $response = $this->withHeaders(['Origin' => config('cors.allowed_origins')[0], 'Access-Control-Request-Method' => 'POST', 'Access-Control-Request-Headers' => 'content-type,x-csrf-token'])
            ->options('/api/home/sync');
        $response->assertSuccessful()->assertHeader('Access-Control-Allow-Origin', config('cors.allowed_origins')[0])->assertHeader('Access-Control-Allow-Credentials', 'true');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_actual_response_does_not_grant_an_untrusted_origin(): void
    {
        $response = $this->withHeader('Origin', 'https://untrusted.example')->get('/api/items');
        // 単一許可Originはライブラリが固定で返す。要求元と不一致なら読取り許可にはならない。
        $response->assertForbidden()->assertHeader('Access-Control-Allow-Origin', config('cors.allowed_origins')[0]);
        $this->assertNotSame('https://untrusted.example', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_server_error_hides_diagnostics_and_preserves_cors(): void
    {
        Route::middleware('web')->get('/api/_foundation/server-error', function () {
            throw new RuntimeException('Private diagnostic details.');
        });
        $response = $this->withHeaders(['Accept' => 'text/html', 'Origin' => config('cors.allowed_origins')[0]])->get('/api/_foundation/server-error');
        $response->assertStatus(500)->assertExactJson(['message' => 'Internal Server Error'])
            ->assertHeader('Access-Control-Allow-Origin', config('cors.allowed_origins')[0]);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_missing_api_route_is_json_and_not_cacheable(): void
    {
        $response = $this->withHeader('Accept', 'text/html')->get('/api/not-a-route');
        $response->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }
}
