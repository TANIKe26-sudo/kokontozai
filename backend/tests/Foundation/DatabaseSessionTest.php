<?php

namespace Tests\Foundation;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\RegistersFoundationRoutes;

/** 作成: 2026-12-09 / G08。実DB保存とCookieからの復元を検証。リクエスト間で認証・sessionメモリを破棄。 */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: arrayの代用でなくdatabaseドライバーによる保存と認証復元。
 * 入力: User2人 → 試験限定loginへGET → DBのsessions.user_idと暗号化Cookieを取得。
 * 呼出し: resetRequestStateで認証guard・session driverのメモリを破棄し、readUsingCookie(暗号化Cookie)でidentityへGET。
 * 期待: Cookieに対応したUser/markerを復元し混同しない。Secure/HttpOnly/SameSite=None/Domainなし/10080分の属性。
 * 入力: sessions.last_activityを期限前/期限超過へ変更 → 同じCookieでGET → 前者200と利用時刻更新、後者403。DB変更はrollback。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class DatabaseSessionTest extends DatabaseTestCase
{
    use CreatesTestData, RegistersFoundationRoutes;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
        $this->resetRequestState();
        $this->registerFoundationRoutes();
    }

    public function test_database_session_is_restored_from_cookie_and_users_remain_separate(): void
    {
        $first = $this->createUser();
        $second = $this->createUser();
        $one = $this->get('/api/_foundation/login/'.$first->id)->assertOk();
        $cookieOne = $one->getCookie(config('session.cookie'), false);
        $idOne = $one->getCookie(config('session.cookie'))->getValue();
        $this->assertTrue($cookieOne->isSecure());
        $this->assertTrue($cookieOne->isHttpOnly());
        $this->assertSame('none', $cookieOne->getSameSite());
        $this->assertContains($cookieOne->getDomain(), [null, '']);
        $this->assertEqualsWithDelta(10080 * 60, $cookieOne->getExpiresTime() - time(), 3);
        $this->assertSame($first->id, (int) DB::table('sessions')->where('id', $idOne)->value('user_id'));

        $this->resetRequestState();
        $two = $this->get('/api/_foundation/login/'.$second->id)->assertOk();
        $cookieTwo = $two->getCookie(config('session.cookie'), false);
        $this->assertNotSame($idOne, $two->getCookie(config('session.cookie'))->getValue());
        $this->readUsingCookie($cookieOne->getValue())->assertOk()->assertExactJson(['user_id' => $first->id, 'marker' => 'user-'.$first->id]);
        $this->readUsingCookie($cookieTwo->getValue())->assertOk()->assertExactJson(['user_id' => $second->id, 'marker' => 'user-'.$second->id]);
    }

    public function test_idle_expiry_and_activity_refresh_are_read_from_database(): void
    {
        $user = $this->createUser();
        $login = $this->get('/api/_foundation/login/'.$user->id)->assertOk();
        $cookie = $login->getCookie(config('session.cookie'), false)->getValue();
        $id = $login->getCookie(config('session.cookie'))->getValue();
        DB::table('sessions')->where('id', $id)->update(['last_activity' => time() - 10080 * 60 + 60]);
        $this->readUsingCookie($cookie)->assertOk();
        $this->assertEqualsWithDelta(time(), (int) DB::table('sessions')->where('id', $id)->value('last_activity'), 3);
        DB::table('sessions')->where('id', $id)->update(['last_activity' => time() - 10080 * 60 - 60]);
        $this->readUsingCookie($cookie)->assertForbidden();
    }

    private function readUsingCookie(string $cookie): TestResponse
    {
        $this->resetRequestState();

        return $this->withUnencryptedCookie(config('session.cookie'), $cookie)->get('/api/_foundation/identity');
    }

    private function resetRequestState(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
    }
}
