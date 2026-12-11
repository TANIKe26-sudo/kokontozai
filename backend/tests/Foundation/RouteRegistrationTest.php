<?php

namespace Tests\Foundation;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Tests\TestCase;

/** 作成: 2026-12-09 / G08。業務実装後も使うルート契約試験。501の仮応答は契約にしない。 */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: A01〜A10のHTTPメソッド・URI・Controller・認証・session/CSRF・ロック登録。業務処理や501の仮応答は検証しない。
 * 入力: expected配列の(URI,HTTPメソッド,Controllerメソッド) → routerの登録一覧・gatherRouteMiddlewareを取得。
 * 期待: 各URI1登録、GETにはHEAD、対応Controller一致。全ルートにsession/CSRFと10秒ロック、APIだけauth:web。
 * 前提: HTTP要求を送らないのでHTTP Kernelを明示的に解決する。本番に_foundation試験ルートが残っていないことも確認。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class RouteRegistrationTest extends TestCase
{
    public function test_operation_routes_have_exact_targets_and_session_protection(): void
    {
        // HTTP要求を送らない試験なので、ミドルウェア登録を先に行う。
        $this->app->make(Kernel::class);
        $expected = [
            'auth/google/redirect' => ['GET', 'Auth\\GoogleLoginController@redirect'],
            'auth/google/callback' => ['GET', 'Auth\\GoogleLoginController@callback'],
            'api/csrf-token' => ['GET', 'Api\\CsrfTokenController@__invoke'],
            'api/home/sync' => ['POST', 'Api\\HomeController@sync'],
            'api/pier/bottles' => ['POST', 'Api\\PierController@index'],
            'api/bottles/open' => ['POST', 'Api\\BottleController@open'],
            'api/bottles/reactions' => ['POST', 'Api\\BottleController@react'],
            'api/bottles' => ['POST', 'Api\\BottleController@store'],
            'api/home/bottles/collect' => ['POST', 'Api\\HomeController@collect'],
            'api/items' => ['GET', 'Api\\ItemController@index'],
        ];
        $routes = collect($this->app['router']->getRoutes()->getRoutes());
        foreach ($expected as $uri => [$method, $action]) {
            $matches = $routes->filter(fn ($r) => $r->uri() === $uri);
            $this->assertCount(1, $matches, $uri);
            $route = $matches->first();
            $this->assertSame($method === 'GET' ? ['GET', 'HEAD'] : ['POST'], $route->methods());
            // invokable Controllerの表示名はクラス名だけなので、実呼出先usesを比較する。
            $this->assertSame('App\\Http\\Controllers\\'.$action, $route->getAction('uses'));
            $middleware = $this->app['router']->gatherRouteMiddleware($route);
            $this->assertContains(StartSession::class, $middleware);
            $this->assertContains(ValidateCsrfToken::class, $middleware);
            $this->assertSame(str_starts_with($uri, 'api/'), in_array('auth:web', $route->gatherMiddleware(), true));
            $this->assertSame(10, $route->locksFor());
            $this->assertSame(10, $route->waitsFor());
        }
        $this->assertFalse($routes->contains(fn ($r) => str_contains($r->uri(), '_foundation')));
    }
}
