<?php

namespace Tests\Foundation;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;
use Throwable;

/** 作成: 2026-12-09 / G08。Dockerのpcntlで別プロセスを使い実fileロック競合を確認。DB・ポートは使用しない。 */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: StartSessionのfileロック。Dockerのpcntl/posixを使用し、DB・外部ポートは使わない。
 * 入力: ランダムなsession ID → 親でsession:IDロックを保持し、子プロセスからdispatchSession(ID)を実行。
 * 期待: 別IDは通過、同じIDは1秒待ってLockTimeoutException。親が解放後は同じIDが200で通り、処理後ロックも解放。
 * dispatchSessionは試験用Route(block(5,1))をRequestへ結び、実StartSession::handleを呼ぶ。
 * 終了時: 子プロセスを回収し、socketと試験専用一時ディレクトリをfinallyで破棄する。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class SessionBlockingTest extends TestCase
{
    public function test_same_session_blocks_across_processes_and_releases_after_request(): void
    {
        $this->assertTrue(function_exists('pcntl_fork'), 'Run this test in the Docker app container.');
        $directory = sys_get_temp_dir().'/kokontozai-g08-lock-'.Str::uuid();
        config(['cache.stores.foundation_lock' => ['driver' => 'file', 'path' => $directory], 'session.block_store' => 'foundation_lock', 'session.lottery' => [0, 100]]);
        $id = Str::random(40);
        $lock = Cache::store('foundation_lock')->lock('session:'.$id, 15);
        $this->assertTrue($lock->get());
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertNotFalse($pair);
        $pid = null;
        try {
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('Could not start the lock contender.');
            }
            if ($pid === 0) {
                fclose($pair[0]);
                try {
                    // A different session must proceed while the original remains locked.
                    $this->dispatchSession(Str::random(40));
                    $this->dispatchSession($id);
                    $result = 'unexpectedly-acquired';
                } catch (LockTimeoutException) {
                    $result = 'same-session-timeout';
                } catch (Throwable $exception) {
                    $result = get_class($exception).': '.$exception->getMessage();
                }
                fwrite($pair[1], $result);
                fclose($pair[1]);
                exit(0);
            }
            fclose($pair[1]);
            stream_set_timeout($pair[0], 6);
            $result = stream_get_contents($pair[0]);
            $this->assertSame('same-session-timeout', $result);
            pcntl_waitpid($pid, $status);
            $pid = null;
            $lock->release();
            $this->assertSame(200, $this->dispatchSession($id)->getStatusCode());
            $probe = Cache::store('foundation_lock')->lock('session:'.$id, 2);
            $this->assertTrue($probe->get(), 'StartSession must release its lock after handling the request.');
            $probe->release();
        } finally {
            $lock->release();
            if (is_int($pid) && $pid > 0) {
                posix_kill($pid, SIGTERM);
                pcntl_waitpid($pid, $status);
            }
            foreach ($pair as $socket) {
                if (is_resource($socket)) {
                    fclose($socket);
                }
            }
            File::deleteDirectory($directory);
        }
    }

    private function dispatchSession(string $id): Response
    {
        $request = Request::create('/api/_foundation/lock', 'GET', [], [config('session.cookie') => $id]);
        $route = (new Route('GET', 'api/_foundation/lock', fn () => response()->json(['ok' => true])))->block(5, 1);
        $request->setRouteResolver(fn () => $route);

        return $this->app->make(StartSession::class)->handle($request, fn () => response()->json(['ok' => true]));
    }
}
