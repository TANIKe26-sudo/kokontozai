<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\InteractsWithApiSession;

class HomeSyncTest extends DatabaseTestCase
{
    use CreatesTestData, InteractsWithApiSession;

    // POST /api/home/sync: 指定カテゴリーを次の30分境界で1件受け取り、同じ枠の権限を再利用する。
    public function test_sync_assigns_one_matching_bottle_at_the_boundary(): void
    {
        $this->travelTo(now()->setTime(12, 29, 59));
        $viewer = $this->createUser();
        $author = $this->createUser();
        $matching = $this->createBottle($author, ['category' => 'romance']);
        $this->createBottle($author, ['category' => 'other']);
        $this->actingAsApiUser($viewer);

        $this->postJson('/api/home/sync', ['categories' => ['romance']])
            ->assertOk()->assertJsonPath('slots', [null, null, null, null]);

        $this->travel(1)->seconds();
        $first = $this->postJson('/api/home/sync', ['categories' => ['romance']])
            ->assertOk()->assertJsonCount(4, 'slots')
            ->assertJsonPath('slots.0.bottle.uuid', $matching->uuid)
            ->assertJsonPath('slots.1', null);
        $this->postJson('/api/home/sync', ['categories' => []])
            ->assertOk()->assertJsonPath('slots.0.open_token', $first->json('slots.0.open_token'));
    }

    // 同期APIに重複カテゴリーを送ると422。省略した場合は回収対象とデコ反応を行単位で返す。
    public function test_sync_preserves_duplicate_decoration_ids_and_validates_categories(): void
    {
        $this->freezeSecond();
        $viewer = $this->createUser();
        $bottle = $this->createBottle($viewer, ['return_time' => now()]);
        $this->recordReaction($this->createUser(), $bottle, 2);
        $this->recordReaction($this->createUser(), $bottle, 2);
        $this->recordReaction($this->createUser(), $bottle, null);
        $this->actingAsApiUser($viewer);

        $this->postJson('/api/home/sync', ['categories' => ['other', 'other']])->assertUnprocessable();
        $response = $this->postJson('/api/home/sync')->assertOk()
            ->assertJsonPath('returnable_bottles.0.bottle.uuid', $bottle->uuid)
            ->assertJsonPath('returnable_bottles.0.reactions', [['decoration_id' => 2], ['decoration_id' => 2]]);
        $this->postJson('/api/home/sync')->assertOk()
            ->assertJsonPath('returnable_bottles.0.collect_token', $response->json('returnable_bottles.0.collect_token'));
    }

    // 複数境界をまたいだ同期にnullを送ると全種が候補になり、候補不足でも空き枠順に格納する。
    public function test_sync_fills_available_slots_in_order_and_excludes_ineligible_bottles(): void
    {
        $this->travelTo(now()->setTime(13, 30, 0));
        $viewer = $this->createUser(['last_sync_time' => now()->subHours(2)]);
        $author = $this->createUser();
        $existing = $this->createBottle($author);
        $this->setHomeSlot($viewer, 2, $existing->uuid);
        $this->recordReaction($viewer, $existing, null);
        $this->createBottle($viewer);
        $this->createBottle($author, ['return_time' => now()]);
        $excluded = $this->createBottle($author);
        $this->recordReaction($viewer, $excluded, null);
        $decorated = $this->createBottle($author, ['category' => 'romance']);
        $this->recordReaction($viewer, $decorated, 2);
        $unreacted = $this->createBottle($author, ['category' => 'romance']);
        $plain = $this->createBottle($author);
        $this->recordReaction($author, $plain, null);
        $this->actingAsApiUser($viewer);

        $response = $this->postJson('/api/home/sync', ['categories' => null])->assertOk();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $slots = $response
            ->assertJsonPath('slots.1.bottle.uuid', $existing->uuid)
            ->assertJsonPath('slots.3', null)
            ->assertJsonPath('server_time', now()->setTimezone('Asia/Tokyo')->format(DATE_RFC3339))
            ->assertJsonPath('next_arrival_at', now()->addMinutes(30)->setTimezone('Asia/Tokyo')->format(DATE_RFC3339))
            ->json('slots');
        $this->assertEqualsCanonicalizing([$unreacted->uuid, $plain->uuid], [
            $slots[0]['bottle']['uuid'], $slots[2]['bottle']['uuid'],
        ]);
        $this->assertTrue($viewer->refresh()->last_sync_time->eq(now()));

        $last = $this->createBottle($author);
        $this->travel(30)->minutes();
        $this->postJson('/api/home/sync')->assertOk()->assertJsonPath('slots.3.bottle.uuid', $last->uuid);
        $this->createBottle($author);
        $this->travel(30)->minutes();
        $this->postJson('/api/home/sync')->assertOk()->assertJsonPath('slots.3.bottle.uuid', $last->uuid);
        $this->assertTrue($viewer->refresh()->last_sync_time->eq(now()));
    }

    // 不正入力や未認証では同期時刻を変えず、空配列では受信せずに同期時刻を進める。
    public function test_sync_handles_empty_and_invalid_categories(): void
    {
        $this->freezeSecond();
        $previous = now()->subHour();
        $viewer = $this->createUser(['last_sync_time' => $previous]);
        $this->createBottle($this->createUser());
        $route = '/api/home/sync';
        $this->postJson($route)->assertForbidden();
        $this->actingAsApiUser($viewer);
        foreach (['', 'other', (object) [], [1], ['invalid'], [' other '], ['other', 'other']] as $categories) {
            $this->postJson($route, ['categories' => $categories])->assertUnprocessable();
        }
        $this->assertTrue($viewer->refresh()->last_sync_time->eq($previous));
        $this->postJson($route, ['categories' => []])->assertOk()->assertJsonPath('slots', [null, null, null, null]);
        $this->assertTrue($viewer->refresh()->last_sync_time->eq(now()));
        $this->postJson($route)->assertOk()->assertJsonPath('slots', [null, null, null, null]);
    }

    // 同期時刻の保存直後に例外を起こすと、枠と時刻が戻り、新しい権限も発行されない。
    public function test_sync_rolls_back_slots_and_timestamp_on_failure(): void
    {
        $this->freezeSecond();
        $previous = now()->subHour();
        $viewer = $this->createUser(['last_sync_time' => $previous]);
        $bottle = $this->createBottle($this->createUser());
        $this->actingAsApiUser($viewer);
        $event = 'eloquent.updated: '.User::class;
        Event::listen($event, static function () {
            throw new RuntimeException('Simulated failure after sync update.');
        });

        try {
            $this->postJson('/api/home/sync')->assertServerError();
            $this->assertTrue($viewer->refresh()->last_sync_time->eq($previous));
            $this->assertDatabaseHas('home_states', ['user_id' => $viewer->id, 'slot1' => null]);
            $this->assertEmpty(session()->get('operation_tokens', []));
        } finally {
            Event::forget($event);
        }

        $this->postJson('/api/home/sync')->assertOk()->assertJsonPath('slots.0.bottle.uuid', $bottle->uuid);
    }
}
