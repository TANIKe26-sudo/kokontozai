<?php

namespace Tests\Support;

use App\Models\User;
use App\Services\OperationTokenService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/** 作成: 2026-12-09 / G08。呼んだテスト中だけ検証ルートを登録。本番ルートから呼ばない。 */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 用途: registerFoundationRoutes()を呼んだ試験中だけ、web/session/CSRFを伴う検証APIを登録する。引数・戻り値なし。
 * 入力/呼出し: GET login/{user}にDBのUser ID → Auth::loginとmarker保存、csrf_tokenを返す。
 * GET identity → 認証User IDとmarker。GET token?operation=...&token=... → 実Service::resolveで権限情報、無効なら403。
 * POST submitにcontentとCSRFヘッダー → 実照合、必須入力422、content=forbiddenは403、正常時success=true。
 * 本番routesから呼ばない。テストのアプリ破棄で登録も破棄する。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
trait RegistersFoundationRoutes
{
    protected function registerFoundationRoutes(): void
    {
        Route::prefix('api/_foundation')->middleware('web')->group(function () {
            Route::get('login/{user}', function (Request $request, string $user) {
                Auth::guard('web')->login(User::findOrFail($user));
                $request->session()->put('foundation_marker', 'user-'.$user);

                return response()->json(['csrf_token' => $request->session()->token()]);
            })->block();
            Route::middleware('auth:web')->group(function () {
                Route::get('identity', function (Request $request) {
                    return response()->json(['user_id' => $request->user()->id, 'marker' => $request->session()->get('foundation_marker')]);
                })->block();
                Route::get('token', function (Request $request, OperationTokenService $tokens) {
                    return response()->json(['user_id' => $request->user()->id, 'permission' => $tokens->resolve($request->query('operation'), $request->query('token'))]);
                })->block();
                Route::post('submit', function (Request $request) {
                    $data = $request->validate(['content' => ['required', 'string']]);
                    if ($data['content'] === 'forbidden') {
                        throw new AuthorizationException;
                    }

                    return response()->json(['success' => true]);
                })->middleware(EnforceCsrf::class)->block();
            });
        });
    }
}
