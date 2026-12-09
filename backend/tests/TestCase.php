<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 用途: DBを使わないLaravel試験の基底。直接実行する試験メソッドは持たない。
 * 利用: Feature/Unit試験で継承し、get/postやapp()->make()を呼ぶ。DB試験はDatabaseTestCaseを継承する。
 * 初期化: LaravelのConsole Kernelまでを準備。HTTP要求なしにルート内部を見る場合はHTTP Kernelも解決する。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
abstract class TestCase extends BaseTestCase
{
    //
}
