<?php

namespace Tests\Foundation;

use Illuminate\Foundation\Application;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\TestCase;

/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: DatabaseTestCaseの誤接続防止。DBのレコード操作は行わない。
 * 入力: local環境、moyattou_local、DB_URL、read/write接続上書きの各設定。
 * 呼出し: 試験用DatabaseTestCaseインスタンスのbeginDatabaseTransaction()。
 * 期待: RuntimeExceptionに理由が含まれ、DB接続一覧が空のまま。設定は各試験のアプリ破棄時にリセット。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class DatabaseSafetyTest extends TestCase
{
    public function test_development_environment_is_rejected_before_connecting(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $this->assertRejected('testing environment');
    }

    public function test_development_database_is_rejected_before_connecting(): void
    {
        config(['database.connections.mysql.database' => 'moyattou_local']);
        $this->assertRejected('moyattou_test');
    }

    public function test_url_override_is_rejected_before_connecting(): void
    {
        config(['database.connections.mysql.url' => 'mysql://invalid/another_database']);
        $this->assertRejected('DB_URL');
    }

    public function test_read_write_override_is_rejected_before_connecting(): void
    {
        config(['database.connections.mysql.write' => ['database' => 'moyattou_local']]);
        $this->assertRejected('read/write');
    }

    private function assertRejected(string $reason): void
    {
        $probe = new class('probe') extends DatabaseTestCase
        {
            public function useApplication(Application $app): void
            {
                $this->app = $app;
            }
        };
        $probe->useApplication($this->app);

        try {
            $probe->beginDatabaseTransaction();
            $this->fail('An unsafe database configuration was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($reason, $exception->getMessage());
        }

        $this->assertSame([], $this->app['db']->getConnections());
    }
}
