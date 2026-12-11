<?php

namespace Tests\Feature;

use App\Models\Bottle;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\InteractsWithApiSession;

class CollectBottleTest extends DatabaseTestCase
{
    use CreatesTestData, InteractsWithApiSession;

    // POST /api/home/bottles/collect: 期限ちょうどの本人権限で回収し、関連行と権限を整理する。
    public function test_collection_at_deadline_clears_related_rows_and_consumes_token(): void
    {
        $this->freezeSecond();
        $owner = $this->createUser();
        $viewer = $this->createUser();
        $bottle = $this->createBottle($owner, ['return_time' => now()]);
        $this->setHomeSlot($viewer, 1, $bottle->uuid);
        $this->recordReaction($viewer, $bottle, 2);
        $this->actingAsApiUser($owner);
        $token = $this->issueOperationToken('collect', $bottle->uuid, 'home');

        $this->postJson('/api/home/bottles/collect', ['collect_token' => $token])
            ->assertOk()->assertExactJson(['success' => true]);
        $this->assertDatabaseMissing('bottles', ['uuid' => $bottle->uuid]);
        $this->assertDatabaseMissing('reactions', ['bottle_uuid' => $bottle->uuid]);
        $this->assertDatabaseHas('home_states', ['user_id' => $viewer->id, 'slot1' => null]);
        $this->postJson('/api/home/bottles/collect', ['collect_token' => $token])->assertForbidden();
    }

    // 同APIに期限前の権限や不正な文字列を送信すると403または422になる。
    public function test_collection_rejects_future_deadline_and_bad_input(): void
    {
        $owner = $this->createUser();
        $bottle = $this->createBottle($owner);
        $this->actingAsApiUser($owner);
        $token = $this->issueOperationToken('collect', $bottle->uuid, 'home');

        $this->postJson('/api/home/bottles/collect', ['collect_token' => $token])->assertForbidden();
        $this->assertDatabaseHas('bottles', ['uuid' => $bottle->uuid]);
        $this->postJson('/api/home/bottles/collect', ['collect_token' => 'bad'])->assertUnprocessable();
    }

    // 回収APIに他人・削除済み・期限切れ・別セッションの権限を送ると403になる。
    public function test_collection_rejects_unusable_tokens(): void
    {
        $this->freezeSecond();
        $route = '/api/home/bottles/collect';
        $owner = $this->createUser();
        $other = $this->createUser();
        $bottle = $this->createBottle($owner, ['return_time' => now()->subSecond()]);
        $this->setHomeSlot($other, 1, $bottle->uuid);
        $this->recordReaction($other, $bottle, 2);
        $this->actingAsApiUser($other);
        $foreign = $this->issueOperationToken('collect', $bottle->uuid, 'home');
        $this->postJson($route, ['collect_token' => $foreign])->assertForbidden();
        $this->assertDatabaseHas('home_states', ['user_id' => $other->id, 'slot1' => $bottle->uuid]);
        $this->assertDatabaseHas('reactions', ['bottle_uuid' => $bottle->uuid]);
        $this->assertNotNull(session()->get('operation_tokens')[$foreign] ?? null);

        $this->actingAsApiUser($owner);
        $this->postJson($route, ['collect_token' => $foreign])->assertForbidden();
        $deleted = $this->createBottle($owner, ['return_time' => now()]);
        $missing = $this->issueOperationToken('collect', $deleted->uuid, 'home');
        $deleted->delete();
        $this->postJson($route, ['collect_token' => $missing])->assertForbidden();
        $expired = $this->issueOperationToken('collect', $bottle->uuid, 'home');
        $this->travel(config('bottles.operation_token_ttl_seconds'))->seconds();
        $this->postJson($route, ['collect_token' => $expired])->assertForbidden();
        $this->assertDatabaseHas('bottles', ['uuid' => $bottle->uuid]);
    }

    // 削除直後に例外を発生させ、回収APIの500後に同じ権限で再試行できることを確認する。
    public function test_collection_rolls_back_a_failed_delete(): void
    {
        $owner = $this->createUser();
        $bottle = $this->createBottle($owner, ['return_time' => now()->subSecond()]);
        $this->actingAsApiUser($owner);
        $token = $this->issueOperationToken('collect', $bottle->uuid, 'home');
        $event = 'eloquent.deleted: '.Bottle::class;
        Event::listen($event, static function () {
            throw new RuntimeException('Simulated failure after deletion.');
        });

        try {
            $this->postJson('/api/home/bottles/collect', ['collect_token' => $token])->assertServerError();
            $this->assertDatabaseHas('bottles', ['uuid' => $bottle->uuid]);
        } finally {
            Event::forget($event);
        }

        $this->postJson('/api/home/bottles/collect', ['collect_token' => $token])->assertOk();
    }
}
