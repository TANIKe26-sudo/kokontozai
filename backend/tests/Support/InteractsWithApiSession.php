<?php

namespace Tests\Support;

use App\Models\User;
use App\Services\OperationTokenService;
use Illuminate\Http\Request;

/** 作成: 2026-12-09 / G08。業務APIなしで認証と実操作トークンを準備する試験用trait。 */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 用途: DatabaseTestCaseとCreatesTestDataを使うHTTP試験へ、認証済み状態と操作権限を提供する。
 * 期待: 実Serviceを通して発行したトークンが次のHTTP要求でも使用可能。User切替時は以前のセッションと権限を破棄。
 * DB保存/ブラウザCookie復元の試験には使わず、DatabaseSessionTestの実loginとCookie復元で検証する。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
trait InteractsWithApiSession
{
    /** 入力: 保存済みUser。既存guard/セッション/Cookieを破棄し、actingAs(web)と新セッションを準備する。戻り値なし。 */
    public function actingAsApiUser(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $session = $this->app['session']->driver();
        $session->start();
        $session->invalidate();
        $session->regenerateToken();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->actingAs($user, 'web');
        $session->save();
        $this->withCookie(config('session.cookie'), $session->getId());
    }

    /** 入力: open/reaction/collect、UUID、提示元、枠。実Service::issueを呼び保存して64文字を返す。open/homeは枠1〜4、pierはnull。collectはhome/null。 */
    public function issueOperationToken(string $operation, string $uuid, ?string $source = null, ?int $slot = null): string
    {
        $session = $this->app['session']->driver();
        $session->start();
        $request = Request::create('/api/_foundation/token');
        $request->setLaravelSession($session);
        $token = (new OperationTokenService($request))->issue($operation, $uuid, $source, $slot);
        $session->save();
        $this->withCookie(config('session.cookie'), $session->getId());

        return $token;
    }
}
