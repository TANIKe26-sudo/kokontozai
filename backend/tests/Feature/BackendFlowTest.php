<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BottleOpeningService;
use App\Services\OperationTokenService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;

/**
 * 作成: 2026-12-11 / I-02。投稿・提示・開封・反応・所持品・回収を実APIで結合する。
 * 時刻・利用者・抽選の乱数を固定。実行: docker compose exec app php artisan test --filter=BackendFlowTest
 */
class BackendFlowTest extends DatabaseTestCase
{
    use CreatesTestData;

    private string $actorCookie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 11)->setTime(12, 0));
        config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
        Route::middleware('web')->get('/_flow/login/{id}', function (int $id) {
            Auth::guard('web')->login(User::query()->findOrFail($id));
            request()->session()->regenerate();

            return response()->json(['csrf_token' => csrf_token()]);
        });
    }

    // 2人、ホーム/桟橋、新規デコ/リボン → 一覧と即時使用、反応表示、回収のFK連携まで確認。
    #[DataProvider('routesAndPrizes')]
    public function test_post_offer_open_inventory_react_and_collect(string $source, int $prize): void
    {
        $author = $this->createUser();
        $viewer = $this->createUser();
        $this->asUser($author);
        $post = $this->postJson('/api/bottles', $this->postInput())->assertCreated();
        $uuid = $post->json('uuid');
        $this->assertSame('2026-12-12T00:00:00+09:00', $post->json('return_time'));
        $this->assertDatabaseHas('bottles', ['uuid' => $uuid, 'user_id' => $author->id]);
        $this->postJson('/api/pier/bottles')->assertOk()->assertJsonPath('bottles', []);

        $this->travelTo(now()->addMinutes(30));
        $this->asUser($viewer);
        $offer = $source === 'home'
            ? $this->postJson('/api/home/sync')->assertOk()->json('slots.0')
            : $this->postJson('/api/pier/bottles')->assertOk()->json('bottles.0');
        $this->assertSame($uuid, $offer['bottle']['uuid']);
        $this->forcePrize($prize);
        $open = $this->postJson('/api/bottles/open', ['open_token' => $offer['open_token']])->assertOk();
        $this->assertSame($prize, $open->json('acquired_item.id'));
        $this->assertDatabaseHas('home_states', ['user_id' => $viewer->id, 'slot1' => null]);
        $items = $this->getJson('/api/items')->assertOk();
        $key = $prize === 2 ? 'decorations' : 'ribbons';
        $this->assertContains($prize, array_column($items->json($key), 'id'));
        $this->postJson('/api/bottles/reactions', [
            'reaction_token' => $open->json('reaction_token'), 'decoration_id' => $prize === 2 ? 2 : 1,
        ])->assertOk()->assertExactJson(['success' => true]);
        $this->postJson('/api/bottles', $this->postInput($prize === 103 ? 103 : 101))->assertCreated();
        $this->assertDatabaseCount('user_items', 1);
        $this->postJson('/api/pier/bottles')->assertOk()->assertJsonPath('bottles', []);
        $this->travelTo(now()->addMinutes(30));
        $this->postJson('/api/home/sync')->assertOk()->assertJsonPath('slots', [null, null, null, null]);

        $this->travelTo(now()->setTime(23, 59, 59));
        $this->asUser($author);
        $this->postJson('/api/home/sync')->assertOk()->assertJsonPath('returnable_bottles', []);
        $this->travelTo(now()->addSecond());
        $returned = $this->postJson('/api/home/sync')->assertOk()->json('returnable_bottles.0');
        $this->assertSame($uuid, $returned['bottle']['uuid']);
        $this->assertSame([['decoration_id' => $prize === 2 ? 2 : 1]], $returned['reactions']);
        $this->postJson('/api/home/bottles/collect', ['collect_token' => $returned['collect_token']])->assertOk();
        $this->assertDatabaseMissing('bottles', ['uuid' => $uuid]);
        $this->assertDatabaseMissing('reactions', ['bottle_uuid' => $uuid]);
        $this->assertDatabaseHas('user_items', ['user_id' => $viewer->id, 'item_id' => $prize]);
        $this->postJson('/api/home/bottles/collect', ['collect_token' => $returned['collect_token']])->assertForbidden();
    }

    public static function routesAndPrizes(): array
    {
        return ['home decoration' => ['home', 2], 'pier ribbon' => ['pier', 103]];
    }

    // 反応完了後、デコあり/なしとも新規抽出から除外し、既存枠と提示済みopenを維持する。
    #[DataProvider('decorations')]
    public function test_completed_reaction_excludes_new_offers_and_preserves_existing_grants(?int $decoration): void
    {
        $author = $this->createUser();
        $viewer = $this->createUser();
        $this->asUser($author);
        $uuid = $this->postJson('/api/bottles', $this->postInput())->assertCreated()->json('uuid');
        $this->travelTo(now()->addMinutes(30));
        $this->asUser($viewer);
        $home = $this->postJson('/api/home/sync')->assertOk()->json('slots.0');
        $pier = $this->postJson('/api/pier/bottles')->assertOk()->json('bottles.0');
        $this->forcePrize(null);
        $reaction = $this->postJson('/api/bottles/open', ['open_token' => $pier['open_token']])->assertOk()->json('reaction_token');
        $this->postJson('/api/bottles/reactions', ['reaction_token' => $reaction, 'decoration_id' => $decoration])->assertOk();
        $this->postJson('/api/pier/bottles')->assertOk()->assertJsonPath('bottles', []);
        $this->travelTo(now()->addMinutes(30));
        $sync = $this->postJson('/api/home/sync')->assertOk();
        $this->assertSame($uuid, $sync->json('slots.0.bottle.uuid'));
        $this->assertSame($home['open_token'], $sync->json('slots.0.open_token'));
        $this->assertSame([null, null, null], array_slice($sync->json('slots'), 1));
        $this->postJson('/api/bottles/open', ['open_token' => $home['open_token']])->assertOk();
        $this->travelTo(now()->addMinutes(30));
        $this->postJson('/api/home/sync')->assertOk()->assertJsonPath('slots', [null, null, null, null]);
        $this->travelTo(now()->setTime(0, 0)->addDay());
        $this->asUser($author);
        $this->postJson('/api/home/sync')->assertOk()->assertJsonPath('returnable_bottles.0.reactions', $decoration === null ? [] : [['decoration_id' => 1]]);
    }

    public static function decorations(): array
    {
        return ['decoration' => [1], 'no decoration' => [null]];
    }

    // 提示後に投稿者が回収 → FKによる枠NULL、保存済みopen/reactionは200、collect再送は403。
    public function test_saved_grants_work_after_author_collects_the_bottle(): void
    {
        $author = $this->createUser();
        $viewer = $this->createUser();
        $this->asUser($author);
        $uuid = $this->postJson('/api/bottles', $this->postInput())->assertCreated()->json('uuid');
        $this->travelTo(now()->addMinutes(30));
        $this->asUser($viewer);
        $home = $this->postJson('/api/home/sync')->assertOk()->json('slots.0');
        $pier = $this->postJson('/api/pier/bottles')->assertOk()->json('bottles.0');
        $this->forcePrize(null);
        $reaction = $this->postJson('/api/bottles/open', ['open_token' => $pier['open_token']])->assertOk()->json('reaction_token');
        // セッションを保持したまま、別の投稿者セッションをHTTP要求間で復元する。
        $viewerCookie = $this->actorCookie;
        $this->travelTo(now()->setTime(0, 0)->addDay());
        $this->asUser($author);
        $collect = $this->postJson('/api/home/sync')->assertOk()->json('returnable_bottles.0.collect_token');
        $this->postJson('/api/home/bottles/collect', ['collect_token' => $collect])->assertOk();
        $this->assertDatabaseHas('home_states', ['user_id' => $viewer->id, 'slot1' => null]);
        $this->useCookie($viewerCookie);
        $this->postJson('/api/bottles/open', ['open_token' => $home['open_token']])->assertOk();
        $this->postJson('/api/bottles/reactions', ['reaction_token' => $reaction, 'decoration_id' => null])->assertOk();
        $this->assertDatabaseMissing('reactions', ['bottle_uuid' => $uuid]);
        $this->assertSame(0, DB::table('bottles')->where('uuid', $uuid)->count());
    }

    private function postInput(?int $ribbon = 101): array
    {
        return ['content' => '結合テストの投稿', 'category' => 'other', 'ribbon_id' => $ribbon, 'return_duration' => 12];
    }

    private function asUser(User $user): void
    {
        $this->resetClient();
        $response = $this->get('/_flow/login/'.$user->id)->assertOk();
        $this->actorCookie = $response->getCookie(config('session.cookie'), false)->getValue();
        $this->useCookie($this->actorCookie);
    }

    private function useCookie(string $cookie): void
    {
        $this->resetClient();
        $this->withCredentials()->withUnencryptedCookie(config('session.cookie'), $cookie);
    }

    private function resetClient(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
    }

    private function forcePrize(?int $id): void
    {
        $this->app->bind(BottleOpeningService::class, function ($app) use ($id) {
            $service = Mockery::mock(BottleOpeningService::class, [$app->make(OperationTokenService::class)])
                ->makePartial()->shouldAllowMockingProtectedMethods();
            $service->shouldReceive('randomInt')->with(1, 100)->andReturn($id === null ? 100 : 1);
            if ($id !== null) {
                $service->shouldReceive('randomInt')->with(0, 19)->andReturn($id === 2 ? 0 : 12);
            }

            return $service;
        });
    }
}
