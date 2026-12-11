<?php

namespace Tests\Support;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/** 作成: 2026-12-09 / G08。テスト時も実CSRF照合を行う。本番設定には登録しない。 */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 用途: RegistersFoundationRoutesのsubmitルートだけで使うテスト用ミドルウェア。
 * 入力: sessionのCSRFトークンとPOSTのX-CSRF-TOKEN。Laravelの通常照合をそのまま利用する。
 * 変更点: runningUnitTests()をfalseにし、テスト環境での照合省略を防ぐ。欠落/不一致419、正しい値は後続へ。本番登録はしない。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class EnforceCsrf extends ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
