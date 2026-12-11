<?php

namespace Tests\Feature;

use App\Models\HomeState;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request as GoogleRequest;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;

/**
 * 作成: 2026-12-11 / A-03。実SocialiteとDBセッションを通し、GoogleのHTTP通信だけを代替。
 * 入力・呼出先・期待値は各試験に記載。実Googleログインの証明には使用しない。
 * 実行: docker compose exec app php artisan test --filter=GoogleLoginTest
 */
class GoogleLoginTest extends DatabaseTestCase
{
    use CreatesTestData;

    private MockHandler $google;

    private array $history = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://localhost:8000/auth/google/callback',
            'cors.allowed_origins' => ['https://frontend.example'],
            'session.driver' => 'database',
            'session.lottery' => [0, 100],
        ]);
        $this->resetRequest();
        $this->google = new MockHandler;
        $stack = HandlerStack::create($this->google);
        $stack->push(Middleware::history($this->history));
        $client = new Client(['handler' => $stack]);
        Socialite::extend('google', function ($app) use ($client) {
            $config = $app['config']['services.google'];

            return (new GoogleProvider($app['request'], $config['client_id'], $config['client_secret'], $config['redirect']))
                ->setHttpClient($client);
        });
    }

    // GET redirect → Google宛302、stateをDBセッションに保存。callback URI・scopeも確認。
    public function test_redirect_stores_state_and_uses_configured_callback(): void
    {
        [$state] = $this->beginLogin();
        $this->assertNotEmpty($state);
        $this->assertSame([], $this->history);
    }

    // 正常code/state、Google sub → Userと空4枠を同時作成。実Cookie復元でCSRF APIまで認証が継続。
    public function test_new_login_initializes_user_rotates_session_and_restores_authentication(): void
    {
        $this->travelTo(now()->startOfSecond());
        [$state, $oldId] = $this->beginLogin();
        $this->queueGoogleUser('google-new-user');
        $response = $this->get('/auth/google/callback?'.http_build_query([
            'code' => 'test-code', 'state' => $state, 'redirect' => 'https://untrusted.example',
        ]))->assertRedirect('https://frontend.example/');
        $user = User::query()->sole();
        $this->assertSame('google-new-user', $user->google_sub);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $user->created_at->format('Y-m-d H:i:s'));
        $this->assertTrue($user->created_at->equalTo($user->last_sync_time));
        $this->assertSame([null, null, null, null], array_values($user->homeState->only(['slot1', 'slot2', 'slot3', 'slot4'])));
        $this->assertDatabaseCount('home_states', 1);
        $this->assertAuthenticatedAs($user, 'web');
        $newId = $response->getCookie(config('session.cookie'))->getValue();
        $this->assertNotSame($oldId, $newId);
        $this->assertFalse(DB::table('sessions')->where('id', $oldId)->exists());
        $this->assertSame(2, count($this->history));
        parse_str((string) $this->history[0]['request']->getBody(), $tokenRequest);
        $this->assertSame('test-code', $tokenRequest['code']);
        $this->assertSame(config('services.google.redirect'), $tokenRequest['redirect_uri']);
        $cookie = $response->getCookie(config('session.cookie'), false)->getValue();
        $this->resetRequest();
        $csrf = $this->withCredentials()->withUnencryptedCookie(config('session.cookie'), $cookie)->getJson('/api/csrf-token')->assertOk();
        $this->assertIsString($csrf->json('csrf_token'));
        $this->assertNotEmpty($csrf->json('csrf_token'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    // 同じsubで2回ログイン → 件数・既存枠・初期時刻・同期時刻を維持。
    public function test_repeated_login_preserves_existing_home_and_dates(): void
    {
        $user = $this->createUser(['google_sub' => 'existing-sub', 'created_at' => now()->subDays(3), 'last_sync_time' => now()->subHours(2)]);
        $this->setHomeSlot($user, 2, $this->createBottle($user)->uuid);
        $before = $user->fresh()->getAttributes();
        $home = $user->homeState->getAttributes();
        for ($i = 0; $i < 2; $i++) {
            [$state] = $this->beginLogin();
            $this->queueGoogleUser('existing-sub');
            $this->get('/auth/google/callback?code=test&state='.$state)->assertRedirect('https://frontend.example/');
            $this->assertAuthenticatedAs($user, 'web');
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('home_states', 1);
        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->assertSame($home, $user->homeState()->first()->getAttributes());
    }

    // 拒否、code欠落、不正state → 403。実Socialiteのstate検証を通し、外部通信・DB登録・認証なし。
    #[DataProvider('invalidCallbacks')]
    public function test_invalid_callback_is_forbidden_without_http_or_database_changes(array $query, bool $start): void
    {
        if ($start) {
            [$state] = $this->beginLogin();
            if (($query['state'] ?? null) === 'valid') {
                $query['state'] = $state;
            }
        }
        $this->get('/auth/google/callback?'.http_build_query($query))->assertForbidden();
        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('home_states', 0);
        $this->assertSame([], $this->history);
    }

    public static function invalidCallbacks(): array
    {
        return [
            'denied' => [['error' => 'access_denied', 'state' => 'valid'], true],
            'missing code' => [['state' => 'valid'], true],
            'array code' => [['code' => ['invalid'], 'state' => 'valid'], true],
            'missing state' => [['code' => 'test'], true],
            'mismatch' => [['code' => 'test', 'state' => 'wrong'], true],
            'array state' => [['code' => 'test', 'state' => ['invalid']], true],
            'missing session state' => [['code' => 'test', 'state' => 'unknown'], false],
        ];
    }

    // Google応答にsubがない → 403、ユーザー作成なし。
    public function test_missing_google_identifier_is_rejected(): void
    {
        [$state] = $this->beginLogin();
        $this->queueGoogleUser('');
        $this->get('/auth/google/callback?code=test&state='.$state)->assertForbidden();
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest('web');
    }

    // GoogleのOAuth拒否は403。クライアント設定不備・不明応答・Google障害は500として区別する。
    #[DataProvider('googleTokenErrors')]
    public function test_google_token_error_is_classified(int $status, string $body, int $expected): void
    {
        [$state] = $this->beginLogin();
        $this->google->append(new Response($status, ['Content-Type' => 'application/json'], $body));
        $this->get('/auth/google/callback?code=rejected-code&state='.$state)
            ->assertStatus($expected)->assertSessionMissing('state');
        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('home_states', 0);
        $this->assertCount(1, $this->history);
    }

    public static function googleTokenErrors(): array
    {
        return [
            'expired or reused code' => [400, '{"error":"invalid_grant"}', 403],
            'invalid token' => [401, '{"error":"invalid_token"}', 403],
            'access denied' => [403, '{"error":"access_denied"}', 403],
            'invalid client configuration' => [401, '{"error":"invalid_client"}', 500],
            'unauthorized client configuration' => [400, '{"error":"unauthorized_client"}', 500],
            'unrecognized response' => [400, 'not-json', 500],
            'upstream failure' => [503, '{"error":"invalid_grant"}', 500],
        ];
    }

    // ユーザー情報取得時のトークン拒否 → 403、User・HomeStateを作らない。
    public function test_rejected_userinfo_token_is_forbidden(): void
    {
        [$state] = $this->beginLogin();
        $this->google->append(
            new Response(200, [], '{"access_token":"test-token"}'),
            new Response(401, [], '{"error":"invalid_token"}'),
        );
        $this->get('/auth/google/callback?code=test&state='.$state)->assertForbidden();
        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('home_states', 0);
        $this->assertCount(2, $this->history);
    }

    // Googleとの接続失敗 → 認証拒否403に変換しない。DB・ログイン状態に変更なし。
    public function test_google_connection_failure_remains_a_server_error(): void
    {
        [$state] = $this->beginLogin();
        $this->google->append(new ConnectException('Test connection failure', new GoogleRequest('POST', 'https://www.googleapis.com/oauth2/v4/token')));
        $this->get('/auth/google/callback?code=test&state='.$state)->assertStatus(500);
        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('home_states', 0);
    }

    // HomeState作成時の実DBエラー → User作成もrollbackし、DBエラーを認証成功に変換しない。
    public function test_database_failure_rolls_back_user_creation(): void
    {
        [$state] = $this->beginLogin();
        $this->queueGoogleUser('rollback-sub');
        $dispatcher = HomeState::getEventDispatcher();
        HomeState::setEventDispatcher(clone $dispatcher);
        HomeState::creating(function () {
            DB::table('home_states')->insert(['user_id' => 0]);
        });
        $this->withoutExceptionHandling();
        try {
            try {
                $this->get('/auth/google/callback?code=test&state='.$state);
                $this->fail('Expected a foreign key violation.');
            } catch (QueryException $exception) {
                $this->assertSame(1452, $exception->errorInfo[1]);
            }
        } finally {
            HomeState::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('home_states', 0);
        $this->assertGuest('web');
    }

    private function queueGoogleUser(string $sub): void
    {
        $this->google->append(
            new Response(200, [], json_encode(['access_token' => 'test-access-token', 'expires_in' => 3600])),
            new Response(200, [], json_encode(['sub' => $sub, 'name' => 'Test user'])),
        );
    }

    // 消費済みstateを再送 → Socialiteが拒否し、Googleへの再通信と二重登録を行わない。
    public function test_callback_state_cannot_be_replayed(): void
    {
        [$state] = $this->beginLogin();
        $this->queueGoogleUser('replay-sub');
        $response = $this->get('/auth/google/callback?code=test&state='.$state)->assertStatus(302);
        $cookie = $response->getCookie(config('session.cookie'), false)->getValue();
        $this->resetRequest();
        $this->withUnencryptedCookie(config('session.cookie'), $cookie)
            ->get('/auth/google/callback?code=test&state='.$state)->assertForbidden();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('home_states', 1);
        $this->assertCount(2, $this->history);
    }

    // HomeStateの重複キー → google_subの登録競合と混同せず、エラーと全体rollback。
    public function test_unrelated_duplicate_key_is_not_treated_as_success(): void
    {
        [$state] = $this->beginLogin();
        $this->queueGoogleUser('duplicate-home-sub');
        $dispatcher = HomeState::getEventDispatcher();
        HomeState::setEventDispatcher(clone $dispatcher);
        HomeState::creating(function (HomeState $home) {
            DB::table('home_states')->insert(['user_id' => $home->user_id]);
        });
        $this->withoutExceptionHandling();
        try {
            try {
                $this->get('/auth/google/callback?code=test&state='.$state);
                $this->fail('Expected a duplicate home key violation.');
            } catch (UniqueConstraintViolationException $exception) {
                $this->assertSame(1062, $exception->errorInfo[1]);
            }
        } finally {
            HomeState::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('home_states', 0);
        $this->assertGuest('web');
    }

    private function beginLogin(): array
    {
        $this->resetRequest();
        $response = $this->get('/auth/google/redirect')->assertStatus(302);
        $this->assertSame('accounts.google.com', parse_url($response->headers->get('Location'), PHP_URL_HOST));
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('test-client-id', $query['client_id']);
        $this->assertSame(config('services.google.redirect'), $query['redirect_uri']);
        $this->assertSame('openid profile email', $query['scope']);
        $id = $response->getCookie(config('session.cookie'))->getValue();
        $payload = unserialize(base64_decode(DB::table('sessions')->where('id', $id)->value('payload')));
        $this->assertSame($query['state'], $payload['state']);
        $cookie = $response->getCookie(config('session.cookie'), false)->getValue();
        $this->resetRequest();
        $this->withUnencryptedCookie(config('session.cookie'), $cookie);

        return [$query['state'], $id];
    }

    private function resetRequest(): void
    {
        Socialite::forgetDrivers();
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
    }
}
