<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\TestCase;

/**
 * Single-connection tests only. Do not run DDL, commit the outer transaction,
 * or combine this class with RefreshDatabase/DatabaseMigrations/DatabaseTruncation.
 */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 用途: 実MySQLを使う試験で継承する基底。DB不要の試験にはTests\\TestCaseを使う。
 * 入力: testing環境・mysql設定・moyattou_test。beginDatabaseTransactionはLaravelのsetUpから自動呼出し。
 * 動作/期待: 設定とSELECT DATABASE()を確認してからtransaction開始。誤接続は書込み前に例外、終了時はrollback・切断。
 * 禁止: DDL、RefreshDatabase等の初期化trait、外側transactionのcommit、別接続・別プロセスから同じ試験データを扱うこと。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
abstract class DatabaseTestCase extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as private beginVerifiedDatabaseTransaction;
    }

    final protected function connectionsToTransact(): array
    {
        return ['mysql'];
    }

    // Laravel calls this during parent::setUp(), before the test body runs.
    final public function beginDatabaseTransaction(): void
    {
        $config = $this->app['config'];

        if (! $this->app->environment('testing') || $config->get('database.default') !== 'mysql') {
            throw new RuntimeException('DB tests require the testing environment and mysql connection.');
        }

        $settings = $config->get('database.connections.mysql');

        if (($settings['driver'] ?? null) !== 'mysql'
            || ($settings['database'] ?? null) !== 'moyattou_test'
            || ! empty($settings['url'])
            || isset($settings['read']) || isset($settings['write'])) {
            throw new RuntimeException('DB tests require moyattou_test without DB_URL or read/write overrides.');
        }

        $connection = $this->app['db']->connection('mysql');

        // Check the actual write connection too, including already-resolved connections.
        $actual = $connection->getPdo()->query('SELECT DATABASE()')->fetchColumn();

        if ($actual !== 'moyattou_test') {
            throw new RuntimeException('The actual connection is not moyattou_test; no transaction started.');
        }

        $this->beginVerifiedDatabaseTransaction();
    }
}
