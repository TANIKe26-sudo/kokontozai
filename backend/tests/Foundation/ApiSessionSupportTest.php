<?php

namespace Tests\Foundation;

use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\InteractsWithApiSession;
use Tests\Support\RegistersFoundationRoutes;

/** 作成: 2026-12-09 / G08。認証・トークン補助が実HTTP要求でも有効で、利用者間に漏れないことを確認。 */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: 認証・操作トークン補助を後続のHTTP試験から使用できること。
 * 入力: User2人、Bottle、open/home/slot2 → actingAsApiUser/issueOperationToken → GET検証ルートでUserと実Serviceのresolve結果が一致。
 * 入力: 同じトークンを別Userへ切替後に送信 → 403。新しく発行した値は異なり、そのUserで正常に使える。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class ApiSessionSupportTest extends DatabaseTestCase
{
    use CreatesTestData, InteractsWithApiSession, RegistersFoundationRoutes;

    public function test_real_tokens_and_users_are_available_in_http_and_isolated_on_user_switch(): void
    {
        $this->registerFoundationRoutes();
        $first = $this->createUser();
        $second = $this->createUser();
        $bottle = $this->createBottle($second);
        $this->actingAsApiUser($first);
        $token = $this->issueOperationToken('open', $bottle->uuid, 'home', 2);
        $url = '/api/_foundation/token?'.http_build_query(['operation' => 'open', 'token' => $token]);
        $this->get($url)->assertOk()->assertJsonPath('user_id', $first->id)
            ->assertJsonPath('permission.uuid', $bottle->uuid)->assertJsonPath('permission.slot', 2);
        $this->actingAsApiUser($second);
        $this->get($url)->assertForbidden();
        $this->get('/api/_foundation/identity')->assertOk()->assertJsonPath('user_id', $second->id);
        $replacement = $this->issueOperationToken('open', $bottle->uuid, 'home', 2);
        $this->assertNotSame($token, $replacement);
        $this->get('/api/_foundation/token?'.http_build_query(['operation' => 'open', 'token' => $replacement]))
            ->assertOk()->assertJsonPath('user_id', $second->id);
    }
}
