<?php

namespace Tests\Concurrency;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use Tests\Support\CreatesTestData;
use Tests\TestCase;

/**
 * 作成: 2026-12-11 / I-03。独立PHPプロセス・一時MySQLによる7種類の競合試験。
 * 実行: backendで ./tests/Concurrency/Run-BusinessConcurrency.ps1
 * 入力: runnerが発行するCONCURRENCY_DB_HOSTとCONCURRENCY_RUN_DIR。
 * 開始barrierと実DB行ロックで重ね、応答・最終DB・抽選数を検証する。
 */
class BusinessConcurrencyTest extends TestCase
{
    use CreatesTestData;

    private string $directory;

    private array $processes = [];

    protected function setUp(): void
    {
        if (! getenv('CONCURRENCY_DB_HOST')) {
            $this->markTestSkipped('Use tests/Concurrency/Run-BusinessConcurrency.ps1.');
        }
        parent::setUp();
        $root = Environment::configure($this->app);
        $this->directory = $root.'/'.bin2hex(random_bytes(6));
        File::makeDirectory($this->directory, 0755, true);
        $this->assertSame('moyattou_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        DB::unprepared(file_get_contents(database_path('schema.sql')));
        config(['database.connections.blocker' => config('database.connections.mysql')]);
        Environment::freeze('2026-12-11 12:00:00');
        Environment::fixedDraw($this->app, $this->directory);
        Route::middleware('web')->get('/_concurrency/login/{id}', function (int $id) {
            Auth::guard('web')->login(User::query()->findOrFail($id));
            request()->session()->regenerate();

            return response()->json(['csrf' => csrf_token()]);
        });
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->processes as $process) {
                if (is_resource($process)) {
                    if (proc_get_status($process)['running']) {
                        proc_terminate($process, 9);
                    }
                    proc_close($process);
                }
            }
            if (isset($this->directory)) {
                DB::connection('blocker')->rollBack();
                DB::disconnect('blocker');
                File::deleteDirectory($this->directory);
            }
        } finally {
            parent::tearDown();
        }
    }

    // 同一Cookie/openを同時送信 → 200/403が各1回、抽選1回、所持1件。
    public function test_same_session_open_is_consumed_once(): void
    {
        $viewer = $this->createUser();
        $this->createBottle($this->createUser());
        $actor = $this->login($viewer);
        $token = $this->asActor($actor)->postJson('/api/pier/bottles')->assertOk()->json('bottles.0.open_token');
        $job = $this->job($actor, '/api/bottles/open', ['open_token' => $token]);
        $results = $this->race([$job, $job], 'users', $viewer->id, true);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([200, 403], $statuses);
        $this->assertSame(1, $this->draws());
        $this->assertDatabaseCount('user_items', 1);
        $this->asActor($actor)->postJson('/api/bottles/open', ['open_token' => $token])->assertForbidden();
    }

    // 同じUserの別セッションで同一境界の同期 → 同一1枠、到着二重計上なし。
    public function test_two_sessions_sync_the_same_arrival_once(): void
    {
        $viewer = $this->createUser();
        $author = $this->createUser();
        for ($i = 0; $i < 3; $i++) {
            $this->createBottle($author);
        }
        $one = $this->login($viewer);
        $two = $this->login($viewer);
        Environment::freeze('2026-12-11 12:30:00');
        $results = $this->race([$this->job($one, '/api/home/sync'), $this->job($two, '/api/home/sync')], 'users', $viewer->id);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $slots = $viewer->homeState()->first()->only(['slot1', 'slot2', 'slot3', 'slot4']);
        $this->assertCount(1, array_filter($slots));
        $this->assertSame($results[0]['json']['slots'][0]['bottle']['uuid'], $results[1]['json']['slots'][0]['bottle']['uuid']);
        $this->assertSame('2026-12-11 12:30:00', $viewer->fresh()->last_sync_time->format('Y-m-d H:i:s'));
    }

    // 同期とホーム開封の同時実行 → 新規ボトルを維持し、旧ボトルの枠だけ解放。
    public function test_sync_and_open_preserve_the_new_arrival(): void
    {
        $viewer = $this->createUser();
        $author = $this->createUser();
        $old = $this->createBottle($author);
        $new = $this->createBottle($author, ['category' => 'romance']);
        $this->setHomeSlot($viewer, 1, $old->uuid);
        $one = $this->login($viewer);
        $token = $this->asActor($one)->postJson('/api/home/sync')->assertOk()->json('slots.0.open_token');
        $two = $this->login($viewer);
        Environment::freeze('2026-12-11 12:30:00');
        $results = $this->race([
            $this->job($one, '/api/bottles/open', ['open_token' => $token]),
            $this->job($two, '/api/home/sync', ['categories' => ['romance']]),
        ], 'users', $viewer->id);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $slots = array_values(array_filter($viewer->homeState()->first()->only(['slot1', 'slot2', 'slot3', 'slot4'])));
        $this->assertSame([$new->uuid], $slots);
        $this->assertSame(1, $this->draws());
    }

    // 別セッションの有効openで同じ品を同時取得 → 抽選2回、取得1回、所持1件。
    public function test_two_valid_opens_award_one_inventory_record(): void
    {
        $viewer = $this->createUser();
        $this->createBottle($this->createUser());
        $one = $this->login($viewer);
        $first = $this->asActor($one)->postJson('/api/pier/bottles')->assertOk()->json('bottles.0.open_token');
        $two = $this->login($viewer);
        $second = $this->asActor($two)->postJson('/api/pier/bottles')->assertOk()->json('bottles.0.open_token');
        $this->assertNotSame($first, $second);
        $results = $this->race([
            $this->job($one, '/api/bottles/open', ['open_token' => $first]),
            $this->job($two, '/api/bottles/open', ['open_token' => $second]),
        ], 'users', $viewer->id);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertSame(2, $this->draws());
        $this->assertSame(1, count(array_filter(array_column(array_column($results, 'json'), 'acquired_item'))));
        $this->assertDatabaseCount('user_items', 1);
        $this->assertDatabaseHas('user_items', ['user_id' => $viewer->id, 'item_id' => 2]);
    }

    // 同じ投稿・Userへ別reactionを同時送信 → 200を2件、先に保存した値を維持して1レコード。
    public function test_two_reactions_preserve_the_first_insert(): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $one = $this->login($viewer);
        $first = $this->reactionToken($one);
        $two = $this->login($viewer);
        $second = $this->reactionToken($two);
        $results = $this->race([
            $this->job($one, '/api/bottles/reactions', ['reaction_token' => $first, 'decoration_id' => 1]),
            $this->job($two, '/api/bottles/reactions', ['reaction_token' => $second, 'decoration_id' => null]),
        ], 'bottles', $bottle->uuid);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertSame(1, array_sum(array_column($results, 'reaction_writes')));
        $winner = $results[0]['reaction_writes'] === 1 ? 1 : null;
        $this->assertDatabaseCount('reactions', 1);
        $this->assertSame($winner, DB::table('reactions')->value('decoration_id'));
    }

    // 回収と反応を同時送信 → 両方200、最終的に投稿・反応・参照枠を削除。
    public function test_collection_and_reaction_leave_no_orphan_rows(): void
    {
        $owner = $this->createUser();
        $viewer = $this->createUser();
        $bottle = $this->createBottle($owner);
        $one = $this->login($viewer);
        $reaction = $this->reactionToken($one);
        $this->setHomeSlot($viewer, 1, $bottle->uuid);
        Environment::freeze('2026-12-12 00:00:00');
        $bottle->update(['return_time' => now()]);
        $two = $this->login($owner);
        $collect = $this->asActor($two)->postJson('/api/home/sync')->assertOk()->json('returnable_bottles.0.collect_token');
        $results = $this->race([
            $this->job($one, '/api/bottles/reactions', ['reaction_token' => $reaction, 'decoration_id' => 1]),
            $this->job($two, '/api/home/bottles/collect', ['collect_token' => $collect]),
        ], 'bottles', $bottle->uuid);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertDatabaseCount('bottles', 0);
        $this->assertDatabaseCount('reactions', 0);
        $this->assertDatabaseHas('home_states', ['user_id' => $viewer->id, 'slot1' => null]);
    }

    // 同一subの初回callback: 両方の初期検索を完了させてからINSERTを競合させ、各1件へ収束。
    public function test_first_google_callbacks_converge_on_one_user_and_home(): void
    {
        $jobs = [];
        for ($i = 0; $i < 2; $i++) {
            $this->resetClient();
            $response = $this->get('/auth/google/redirect')->assertStatus(302);
            parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
            $actor = ['cookie' => $response->getCookie('concurrency_session', false)->getValue()];
            $job = $this->job($actor, '/auth/google/callback?code=test&state='.$query['state']);
            $job['method'] = 'GET';
            $job['mode'] = 'oauth';
            $jobs[] = $job;
        }
        $results = $this->race($jobs);
        $this->assertSame([302, 302], array_column($results, 'status'));
        $this->assertSame(['https://frontend.example/', 'https://frontend.example/'], array_column($results, 'location'));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('home_states', 1);
        $user = User::query()->sole();
        $this->assertSame('concurrent-google-sub', $user->google_sub);
        $this->assertSame([null, null, null, null], array_values($user->homeState->only(['slot1', 'slot2', 'slot3', 'slot4'])));
        $this->assertSame(2, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    private function login(User $user): array
    {
        $this->resetClient();
        $response = $this->get('/_concurrency/login/'.$user->id)->assertOk();

        return ['cookie' => $response->getCookie('concurrency_session', false)->getValue(), 'csrf' => $response->json('csrf')];
    }

    private function resetClient(): void
    {
        Socialite::forgetDrivers();
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
    }

    private function asActor(array $actor): self
    {
        $this->resetClient();

        return $this->withCredentials()->withUnencryptedCookie('concurrency_session', $actor['cookie']);
    }

    private function reactionToken(array $actor): string
    {
        $token = $this->asActor($actor)->postJson('/api/pier/bottles')->assertOk()->json('bottles.0.open_token');

        return $this->postJson('/api/bottles/open', ['open_token' => $token])->assertOk()->json('reaction_token');
    }

    private function job(array $actor, string $path, array $data = []): array
    {
        return $actor + ['path' => $path, 'method' => 'POST', 'data' => $data, 'mode' => 'business'];
    }

    private function draws(): int
    {
        return is_file($this->directory.'/draws') ? count(file($this->directory.'/draws')) : 0;
    }

    private function race(array $jobs, string $table = 'users', int|string|null $key = null, bool $sameSession = false): array
    {
        $blocker = DB::connection('blocker');
        if ($key !== null) {
            $blocker->beginTransaction();
            $blocker->table($table)->where($table === 'bottles' ? 'uuid' : 'id', $key)->lockForUpdate()->first();
        }
        try {
            foreach ($jobs as $id => $job) {
                $job += [
                    'id' => $id, 'directory' => $this->directory, 'lock_table' => $table,
                    'now' => now()->format('Y-m-d H:i:s'),
                ];
                $path = $this->directory.'/job-'.$id.'.json';
                file_put_contents($path, json_encode($job, JSON_THROW_ON_ERROR));
                $process = proc_open([PHP_BINARY, base_path('tests/Concurrency/worker.php'), $path], [
                    0 => ['file', '/dev/null', 'r'],
                    1 => ['file', $this->directory.'/stdout-'.$id, 'w'],
                    2 => ['file', $this->directory.'/stderr-'.$id, 'w'],
                ], $pipes, base_path());
                $this->assertIsResource($process);
                $this->processes[] = $process;
            }
            Environment::waitFor(fn () => count(glob($this->directory.'/ready-*')) === 2, 'two workers ready');
            touch($this->directory.'/go');
            Environment::waitFor(fn () => count(glob($this->directory.'/started-*')) === 2, 'two requests started');
            if ($key !== null) {
                Environment::waitFor(fn () => count(glob($this->directory.'/query-*')) >= ($sameSession ? 1 : 2), 'contending row-lock queries');
                // Both child requests remain in progress while the row lock is held.
                $this->assertSame([], glob($this->directory.'/result-*.json'));
                $blocker->commit();
            } else {
                Environment::waitFor(fn () => count(glob($this->directory.'/lookup-*')) === 2, 'two initial OAuth lookups');
                touch($this->directory.'/lookup-go');
            }
            Environment::waitFor(fn () => count(glob($this->directory.'/result-*.json')) === 2, 'two completed responses');
            $results = [];
            foreach ($jobs as $id => $job) {
                $result = json_decode(file_get_contents($this->directory.'/result-'.$id.'.json'), true, flags: JSON_THROW_ON_ERROR);
                $this->assertArrayNotHasKey('exception', $result, json_encode($result));
                $results[] = $result;
            }
            $this->assertLessThan(min(array_column($results, 'finished')), max(array_column($results, 'started')), 'Request execution intervals must overlap.');

            return $results;
        } finally {
            if ($blocker->transactionLevel() > 0) {
                $blocker->rollBack();
            }
        }
    }
}
