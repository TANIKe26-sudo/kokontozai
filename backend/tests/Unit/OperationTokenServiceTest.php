<?php

namespace Tests\Unit;

use App\Services\OperationTokenService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: 実OperationTokenServiceとLaravelのarrayセッション。全ケースでDB接続なしを検証。
 * 準備: setUpで時刻固定・新規Store。forSession(Store)がRequestへセッションを付けコンテナからServiceを取得。終了時に時刻を解除。
 * DataProvider contexts: (operation,source,slot) → issue(operation,UUID,source,slot)/resolve(operation,token) → 64文字と4項目の権限情報。
 * 入力: 同じ組と86399秒/86400秒の経過 → 再利用で時刻不変、期限到達で403、再発行で別値。設定TTL=10でも境界を確認。
 * 入力: 異なる操作/UUID/提示元/枠/セッション → トークンを混同しない。consume後は403、他トークンは維持。
 * 入力: resolve後に期限到達 → consumeで除去可能。保存/再読込では維持、session無効化では拒否。CSRFとOAuth stateは不変。
 * DataProvider unknownTokensは未知/不正文字列→resolve/consumeで403。invalidContextsは(operation,uuid,source,slot)→issueでInvalidArgumentException、session不変。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class OperationTokenServiceTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000006';

    private ArraySessionHandler $handler;

    private Store $session;

    private OperationTokenService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09 12:00:00', 'Asia/Tokyo'));
        $this->handler = new ArraySessionHandler(10080);
        $this->session = $this->newSession();
        $this->service = $this->forSession($this->session);
    }

    protected function tearDown(): void
    {
        try {
            // Even UUIDs absent from the database can receive a token.
            $this->assertSame([], $this->app['db']->getConnections());
        } finally {
            parent::tearDown();
        }
    }

    #[DataProvider('contexts')]
    public function test_issue_and_resolve_return_the_exact_context(string $operation, ?string $source, ?int $slot): void
    {
        $token = $this->service->issue($operation, self::UUID, $source, $slot);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);
        $this->assertSame(['uuid' => self::UUID, 'source' => $source, 'slot' => $slot, 'issued_at' => now()->getTimestamp()], $this->service->resolve($operation, $token));
    }

    public static function contexts(): array
    {
        return ['home' => ['open', 'home', 1], 'pier' => ['open', 'pier', null], 'reaction' => ['reaction', null, null], 'collect' => ['collect', 'home', null]];
    }

    public function test_reuse_does_not_extend_the_deadline_and_the_exact_deadline_is_denied(): void
    {
        $issuedAt = now()->getTimestamp();
        $token = $this->service->issue('open', self::UUID, 'home', 1);
        $this->travel(86399)->seconds();
        $this->assertSame($token, $this->service->issue('open', self::UUID, 'home', 1));
        $this->assertSame($issuedAt, $this->service->resolve('open', $token)['issued_at']);
        $this->travel(1)->seconds();
        $this->assertDenied(fn () => $this->service->resolve('open', $token));
        $replacement = $this->service->issue('open', self::UUID, 'home', 1);
        $this->assertNotSame($token, $replacement);
        $this->assertSame($issuedAt + 86400, $this->service->resolve('open', $replacement)['issued_at']);
        $this->assertDenied(fn () => $this->service->resolve('open', $token));
    }

    public function test_ttl_comes_from_configuration(): void
    {
        config(['bottles.operation_token_ttl_seconds' => 10]);
        $token = $this->service->issue('reaction', self::UUID);
        $this->travel(9)->seconds();
        $this->assertSame(self::UUID, $this->service->resolve('reaction', $token)['uuid']);
        $this->travel(1)->seconds();
        $this->assertDenied(fn () => $this->service->resolve('reaction', $token));
    }

    public function test_contexts_and_uuids_get_distinct_tokens_without_invalidating_each_other(): void
    {
        $tokens = [];
        foreach ([['open', 'home', 1], ['open', 'home', 2], ['open', 'pier', null], ['reaction', null, null], ['collect', 'home', null]] as [$operation, $source, $slot]) {
            $token = $this->service->issue($operation, self::UUID, $source, $slot);
            $tokens[] = $token;
            $this->assertSame($slot, $this->service->resolve($operation, $token)['slot']);
        }
        $tokens[] = $this->service->issue('open', '00000000-0000-4000-8000-000000000007', 'home', 1);
        $this->assertCount(6, array_unique($tokens));
        $this->assertSame($tokens[0], $this->service->issue('open', self::UUID, 'home', 1));
    }

    public function test_wrong_operation_cannot_resolve_or_consume_a_token(): void
    {
        $token = $this->service->issue('open', self::UUID, 'home', 1);
        $this->assertDenied(fn () => $this->service->resolve('reaction', $token));
        $this->assertDenied(fn () => $this->service->consume('collect', $token));
        $this->assertDenied(fn () => $this->service->resolve('unknown', $token));
        $this->assertSame(self::UUID, $this->service->resolve('open', $token)['uuid']);
    }

    public function test_consumption_removes_only_the_target_and_reissue_gets_a_new_token(): void
    {
        $token = $this->service->issue('open', self::UUID, 'home', 1);
        $reaction = $this->service->issue('reaction', self::UUID);
        $this->service->consume('open', $token);
        $this->assertDenied(fn () => $this->service->resolve('open', $token));
        $this->assertDenied(fn () => $this->service->consume('open', $token));
        $this->assertSame(self::UUID, $this->service->resolve('reaction', $reaction)['uuid']);
        $this->assertNotSame($token, $this->service->issue('open', self::UUID, 'home', 1));
    }

    public function test_a_previously_resolved_token_can_be_removed_after_its_deadline(): void
    {
        $token = $this->service->issue('collect', self::UUID, 'home');
        $this->service->resolve('collect', $token);
        $this->travel(86400)->seconds();
        $this->service->consume('collect', $token);
        $this->assertDenied(fn () => $this->service->resolve('collect', $token));
    }

    public function test_sessions_are_isolated_and_container_resolution_is_not_shared(): void
    {
        $token = $this->service->issue('reaction', self::UUID);
        $other = $this->forSession($this->newSession());
        $this->assertNotSame($this->service, $other);
        $this->assertDenied(fn () => $other->resolve('reaction', $token));
        $this->assertDenied(fn () => $other->consume('reaction', $token));
        $otherToken = $other->issue('reaction', self::UUID);
        $this->assertNotSame($token, $otherToken);
        $this->assertDenied(fn () => $this->service->resolve('reaction', $otherToken));
        $this->assertSame(self::UUID, $this->service->resolve('reaction', $token)['uuid']);
    }

    public function test_token_survives_session_save_and_reload_but_not_invalidation(): void
    {
        $token = $this->service->issue('open', self::UUID, 'pier');
        $id = $this->session->getId();
        $this->session->save();
        $restored = $this->newSession($id);
        $service = $this->forSession($restored);
        $this->assertSame($token, $service->issue('open', self::UUID, 'pier'));
        $this->assertSame(self::UUID, $service->resolve('open', $token)['uuid']);
        $restored->invalidate();
        $this->assertDenied(fn () => $service->resolve('open', $token));
    }

    public function test_csrf_and_oauth_state_are_preserved(): void
    {
        $csrf = $this->session->token();
        $this->session->put('state', 'oauth-state');
        $token = $this->service->issue('reaction', self::UUID);
        $this->assertNotSame($csrf, $token);
        $this->service->consume('reaction', $token);
        $this->assertSame($csrf, $this->session->token());
        $this->assertSame('oauth-state', $this->session->get('state'));
    }

    #[DataProvider('unknownTokens')]
    public function test_unknown_and_malformed_tokens_are_denied(string $token): void
    {
        $this->assertDenied(fn () => $this->service->resolve('open', $token));
        $this->assertDenied(fn () => $this->service->consume('open', $token));
    }

    public static function unknownTokens(): array
    {
        return ['unknown' => [str_repeat('a', 64)], 'empty' => [''], 'short' => ['abc'], 'path' => ['operation_tokens.open']];
    }

    #[DataProvider('invalidContexts')]
    public function test_invalid_issue_arguments_do_not_change_the_session(string $operation, string $uuid, ?string $source, ?int $slot): void
    {
        $before = $this->session->all();
        try {
            $this->service->issue($operation, $uuid, $source, $slot);
            $this->fail('Invalid context was accepted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Invalid operation token context.', $exception->getMessage());
        }
        $this->assertSame($before, $this->session->all());
    }

    public static function invalidContexts(): array
    {
        return [
            'operation' => ['unknown', self::UUID, null, null],
            'uuid' => ['reaction', 'invalid', null, null],
            'home missing slot' => ['open', self::UUID, 'home', null],
            'home zero' => ['open', self::UUID, 'home', 0],
            'home overflow' => ['open', self::UUID, 'home', 5],
            'pier with slot' => ['open', self::UUID, 'pier', 1],
            'reaction source' => ['reaction', self::UUID, 'home', null],
            'collect source' => ['collect', self::UUID, 'pier', null],
            'collect slot' => ['collect', self::UUID, 'home', 1],
        ];
    }

    private function newSession(?string $id = null): Store
    {
        $session = new Store('operation-token-test', $this->handler, $id);
        $session->start();

        return $session;
    }

    private function forSession(Store $session): OperationTokenService
    {
        $request = Request::create('/api/token-test');
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);

        return $this->app->make(OperationTokenService::class);
    }

    private function assertDenied(callable $operation): void
    {
        try {
            $operation();
            $this->fail('An invalid token was accepted.');
        } catch (AuthorizationException $exception) {
            $this->assertSame(403, $exception->status());
        }
    }
}
