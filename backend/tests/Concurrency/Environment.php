<?php

namespace Tests\Concurrency;

use App\Services\BottleOpeningService;
use App\Services\OperationTokenService;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class Environment
{
    public static function configure(Application $app): string
    {
        $host = getenv('CONCURRENCY_DB_HOST');
        $root = getenv('CONCURRENCY_RUN_DIR');
        if (! is_string($host) || ! preg_match('/\Akokontozai-concurrency-[a-f0-9]+\z/', $host)
            || ! is_string($root) || ! preg_match('#\A/tmp/kokontozai-concurrency-[a-f0-9]+\z#', $root)) {
            throw new RuntimeException('Run tests/Concurrency/Run-BusinessConcurrency.ps1 to prepare the test environment.');
        }

        $app['config']->set([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => $host,
            'database.connections.mysql.port' => 3306,
            'database.connections.mysql.database' => 'moyattou_test',
            'database.connections.mysql.username' => 'moyattou',
            'database.connections.mysql.password' => 'concurrency-only-password',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.unix_socket' => '',
            'session.driver' => 'database',
            'session.connection' => 'mysql',
            'session.cookie' => 'concurrency_session',
            'session.lottery' => [0, 100],
            'cache.stores.concurrency' => ['driver' => 'file', 'path' => $root.'/cache'],
            'session.block_store' => 'concurrency',
            'logging.default' => 'single',
            'logging.channels.single.path' => $root.'/application.log',
            'cors.allowed_origins' => ['https://frontend.example'],
            'services.google.client_id' => 'concurrency-client',
            'services.google.client_secret' => 'concurrency-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);
        DB::purge('mysql');
        $app['session']->forgetDrivers();
        $app->forgetInstance('session.store');

        return $root;
    }

    public static function fixedDraw(Application $app, string $directory): void
    {
        $app->bind(BottleOpeningService::class, function ($app) use ($directory) {
            return new class($app->make(OperationTokenService::class), $directory) extends BottleOpeningService
            {
                public function __construct($tokens, private readonly string $directory)
                {
                    parent::__construct($tokens);
                }

                protected function randomInt(int $min, int $max): int
                {
                    if ($min === 1) {
                        file_put_contents($this->directory.'/draws', "draw\n", FILE_APPEND | LOCK_EX);

                        return 1;
                    }

                    return 0;
                }
            };
        });
    }

    public static function waitFor(callable $condition, string $description): void
    {
        $deadline = microtime(true) + 15;
        while (! $condition()) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Timeout: '.$description);
            }
            usleep(10000);
            clearstatcache();
        }
    }

    public static function freeze(string $date): void
    {
        Carbon::setTestNow(Carbon::parse($date, 'Asia/Tokyo'));
    }
}
