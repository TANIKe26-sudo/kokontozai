<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Tests\Concurrency\Environment;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$job = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$result = [];
try {
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    Environment::configure($app);
    Environment::freeze($job['now']);
    Environment::fixedDraw($app, $job['directory']);

    $writes = 0;
    DB::listen(function (QueryExecuted $event) use ($job, &$writes) {
        if (str_starts_with($event->sql, 'insert into `reactions`')) {
            $writes++;
        }
        if ($job['mode'] === 'oauth' && str_starts_with($event->sql, 'select') && str_contains($event->sql, '`google_sub` =')) {
            touch($job['directory'].'/lookup-'.$job['id']);
            Environment::waitFor(fn () => is_file($job['directory'].'/lookup-go'), 'both initial OAuth lookups');
        }
    });
    DB::connection()->beforeExecuting(function (string $sql) use ($job) {
        if (str_contains($sql, 'for update') && str_contains($sql, 'from `'.$job['lock_table'].'`')) {
            touch($job['directory'].'/query-'.$job['id']);
        }
    });
    if ($job['mode'] === 'oauth') {
        Socialite::extend('google', function ($app) {
            $client = new Client(['handler' => HandlerStack::create(new MockHandler([
                new Response(200, [], '{"access_token":"test-access-token"}'),
                new Response(200, [], '{"sub":"concurrent-google-sub"}'),
            ]))]);

            return (new GoogleProvider($app['request'], 'test-client', 'test-secret', 'http://localhost/auth/google/callback'))->setHttpClient($client);
        });
    }

    touch($job['directory'].'/ready-'.$job['id']);
    Environment::waitFor(fn () => is_file($job['directory'].'/go'), 'request start barrier');
    $result['started'] = microtime(true);
    file_put_contents($job['directory'].'/started-'.$job['id'], (string) $result['started']);
    $request = Request::create($job['path'], $job['method'], [], ['concurrency_session' => $job['cookie']], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_CSRF_TOKEN' => $job['csrf'] ?? '',
    ], json_encode($job['data']));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $result += [
        'status' => $response->getStatusCode(),
        'json' => json_decode($response->getContent(), true),
        'location' => $response->headers->get('Location'),
        'reaction_writes' => $writes,
        'finished' => microtime(true),
    ];
} catch (Throwable $exception) {
    $result += ['exception' => get_class($exception).': '.$exception->getMessage(), 'finished' => microtime(true)];
}
file_put_contents($job['directory'].'/result-'.$job['id'].'.json', json_encode($result, JSON_THROW_ON_ERROR));
exit(isset($result['exception']) ? 1 : 0);
