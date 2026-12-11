<?php

namespace Tests\Feature;

use App\Services\BottleOpeningService;
use App\Services\OperationTokenService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\InteractsWithApiSession;

/** 作成 2026-12-11。開封と抽選のHTTP試験。実行 docker compose exec app php artisan test --filter=OpenBottleTest */
class OpenBottleTest extends DatabaseTestCase
{
    use CreatesTestData;
    use InteractsWithApiSession;

    /** ホームの開封トークンと当選境界20でPOSTし、指定枠だけの解放・アイテム取得・反応トークン再利用を確認する。 */
    public function test_opens_matching_home_slot_and_awards_a_new_item(): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->setHomeSlot($viewer, 1, $bottle->uuid);
        $this->setHomeSlot($viewer, 2, $bottle->uuid);
        $this->actingAsApiUser($viewer);
        $reaction = $this->issueOperationToken('reaction', $bottle->uuid);
        $token = $this->issueOperationToken('open', $bottle->uuid, 'home', 2);
        $this->expectDraw(20, 0);

        $response = $this->postJson('/api/bottles/open', ['open_token' => $token])
            ->assertOk()->assertExactJson([
                'acquired_item' => ['id' => 2, 'name' => 'ハグ', 'type' => 'decoration', 'is_default' => false],
                'reaction_token' => $reaction,
            ])->assertSessionMissing("operation_tokens.$token")
            ->assertSessionHas("operation_tokens.$reaction.uuid", $bottle->uuid);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertDatabaseHas('home_states', [
            'user_id' => $viewer->id, 'slot1' => $bottle->uuid, 'slot2' => null, 'slot3' => null, 'slot4' => null,
        ]);
        $this->assertDatabaseHas('user_items', ['user_id' => $viewer->id, 'item_id' => 2]);

        $this->expectDraw();
        $this->postJson('/api/bottles/open', ['open_token' => $token])->assertForbidden();
        $this->assertSame(1, $viewer->items()->count());
    }

    /** 発行後の枠が空・別の投稿、または桟橋由来のトークンをPOSTし、落選境界21でも成功して現在枠を維持する。 */
    #[DataProvider('otherSlotStates')]
    public function test_preserves_current_home_slots(string $source, string $state): void
    {
        $viewer = $this->createUser();
        $author = $this->createUser();
        $bottle = $this->createBottle($author);
        $other = $this->createBottle($author);
        $this->setHomeSlot($viewer, 2, $bottle->uuid);
        $this->setHomeSlot($viewer, 4, $other->uuid);
        $this->actingAsApiUser($viewer);
        $token = $this->issueOperationToken('open', $bottle->uuid, $source, $source === 'home' ? 2 : null);
        $current = match ($state) {
            'empty' => null,
            'replaced' => $other->uuid,
            'same' => $bottle->uuid,
        };
        $this->setHomeSlot($viewer, 2, $current);
        $this->expectDraw(21);

        $response = $this->postJson('/api/bottles/open', ['open_token' => $token]);
        $response->assertOk()->assertJsonPath('acquired_item', null)->assertSessionMissing("operation_tokens.$token");
        $reaction = $response->json('reaction_token');
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $reaction);
        $response->assertSessionHas("operation_tokens.$reaction.operation", 'reaction')
            ->assertSessionHas("operation_tokens.$reaction.uuid", $bottle->uuid);
        $this->assertDatabaseHas('home_states', [
            'user_id' => $viewer->id, 'slot1' => null, 'slot2' => $current, 'slot3' => null, 'slot4' => $other->uuid,
        ]);
        $this->assertDatabaseMissing('user_items', ['user_id' => $viewer->id]);
    }

    public static function otherSlotStates(): array
    {
        return ['empty home slot' => ['home', 'empty'], 'replaced home slot' => ['home', 'replaced'], 'pier' => ['pier', 'same']];
    }

    /** 既所持当選・候補なしをPOSTで確認し、200かつ取得結果nullで所持件数が増えないことを確認する。 */
    #[DataProvider('unawardedDraws')]
    public function test_returns_null_when_a_winning_roll_cannot_add_an_item(bool $hasCandidates): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->grantItem($viewer, 2);
        $this->actingAsApiUser($viewer);
        $token = $this->issueOperationToken('open', $bottle->uuid, 'pier');
        if (! $hasCandidates) {
            DB::table('items')->update(['is_default' => true]);
        }
        $this->expectDraw(1, $hasCandidates ? 0 : null);

        $this->postJson('/api/bottles/open', ['open_token' => $token])->assertOk()
            ->assertJsonPath('acquired_item', null)->assertSessionMissing("operation_tokens.$token");
        $this->assertSame(1, $viewer->items()->count());
        $this->assertDatabaseHas('user_items', ['user_id' => $viewer->id, 'item_id' => 2]);
    }

    public static function unawardedDraws(): array
    {
        return ['owned item' => [true], 'no candidates' => [false]];
    }

    /** 開封トークン発行後に投稿を削除してPOSTし、通常どおり抽選され反応トークンが発行されることを確認する。 */
    public function test_a_deleted_bottle_still_allows_a_draw_and_a_reaction_token(): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->setHomeSlot($viewer, 2, $bottle->uuid);
        $this->actingAsApiUser($viewer);
        $token = $this->issueOperationToken('open', $bottle->uuid, 'home', 2);
        $bottle->delete();
        $this->expectDraw(1, 19);

        $response = $this->postJson('/api/bottles/open', ['open_token' => $token]);
        $response->assertOk()->assertJsonPath('acquired_item.id', 110)->assertSessionMissing("operation_tokens.$token");
        $reaction = $response->json('reaction_token');
        $response->assertSessionHas("operation_tokens.$reaction.operation", 'reaction')
            ->assertSessionHas("operation_tokens.$reaction.uuid", $bottle->uuid);
        $this->assertDatabaseHas('user_items', ['user_id' => $viewer->id, 'item_id' => 110]);
    }

    /** 有効期限ちょうどか用途違いのトークンをPOSTし、403・抽選なし・枠の維持を確認する。 */
    #[DataProvider('invalidContexts')]
    public function test_does_not_draw_for_an_unusable_token(bool $expired): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->setHomeSlot($viewer, 2, $bottle->uuid);
        $this->actingAsApiUser($viewer);
        $token = $expired ? $this->issueOperationToken('open', $bottle->uuid, 'home', 2)
            : $this->issueOperationToken('reaction', $bottle->uuid);
        if ($expired) {
            $this->travel(config('bottles.operation_token_ttl_seconds'))->seconds();
        }
        $this->expectDraw();

        $this->postJson('/api/bottles/open', ['open_token' => $token])->assertForbidden();
        $this->assertDatabaseHas('home_states', ['user_id' => $viewer->id, 'slot2' => $bottle->uuid]);
        $this->assertDatabaseMissing('user_items', ['user_id' => $viewer->id]);
    }

    public static function invalidContexts(): array
    {
        return ['expired' => [true], 'wrong operation' => [false]];
    }

    /** 欠落・型不正・形式不正の開封トークンをPOSTすると、422で抽選されないことを確認する。 */
    #[DataProvider('invalidInputs')]
    public function test_rejects_malformed_open_token(array $input): void
    {
        $viewer = $this->createUser();
        $this->actingAsApiUser($viewer);
        $this->expectDraw();

        $this->postJson('/api/bottles/open', $input)->assertUnprocessable()->assertInvalid(['open_token']);
        $this->assertDatabaseMissing('user_items', ['user_id' => $viewer->id]);
    }

    public static function invalidInputs(): array
    {
        return [
            'missing' => [[]],
            'number' => [['open_token' => 42]],
            'short token' => [['open_token' => str_repeat('a', 63)]],
            'whitespace before token' => [['open_token' => ' '.str_repeat('a', 64)]],
        ];
    }

    /** 所持のINSERT直後に障害を発生させ、POSTの500・枠と所持の巻き戻し・トークンの維持を確認する。 */
    public function test_rolls_back_home_slot_and_inventory_when_the_write_fails(): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->setHomeSlot($viewer, 2, $bottle->uuid);
        $this->actingAsApiUser($viewer);
        $token = $this->issueOperationToken('open', $bottle->uuid, 'home', 2);
        $this->expectDraw(1, 0);
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert into `user_items`')) {
                throw new RuntimeException('Injected inventory write failure');
            }
        });

        $this->postJson('/api/bottles/open', ['open_token' => $token])->assertInternalServerError()
            ->assertSessionHas('operation_tokens', fn ($tokens) => array_keys($tokens) === [$token]);
        $this->assertDatabaseHas('home_states', ['user_id' => $viewer->id, 'slot2' => $bottle->uuid]);
        $this->assertDatabaseMissing('user_items', ['user_id' => $viewer->id]);
    }

    private function expectDraw(?int $roll = null, ?int $index = null): void
    {
        $this->app->bind(BottleOpeningService::class, function ($app) use ($roll, $index) {
            $service = Mockery::mock(BottleOpeningService::class, [$app->make(OperationTokenService::class)])
                ->makePartial()->shouldAllowMockingProtectedMethods();

            if ($roll === null) {
                $service->shouldNotReceive('randomInt');
            } else {
                $service->shouldReceive('randomInt')->once()->with(1, 100)->andReturn($roll);
                if ($index !== null) {
                    $service->shouldReceive('randomInt')->once()->with(0, 19)->andReturn($index);
                }
            }

            return $service;
        });
    }
}
