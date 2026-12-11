<?php

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\InteractsWithApiSession;

/** 作成 2026-12-11。リアクションのHTTP試験。実行 docker compose exec app php artisan test --filter=ReactionTest */
class ReactionTest extends DatabaseTestCase
{
    use CreatesTestData;
    use InteractsWithApiSession;

    /** null・既定・本人所持のデコをPOST /api/bottles/reactionsへ送り、1件登録、所持維持、トークン消費を確認する。 */
    #[DataProvider('usableDecorations')]
    public function test_records_reaction_and_consumes_token(?int $decorationId): void
    {
        $viewer = $this->createUser();
        $this->grantItem($viewer, 2);
        $bottle = $this->createBottle($this->createUser());
        $this->actingAsApiUser($viewer);
        $token = $this->issueOperationToken('reaction', $bottle->uuid);
        $input = ['reaction_token' => $token, 'decoration_id' => $decorationId];

        $response = $this->postJson('/api/bottles/reactions', $input)
            ->assertOk()->assertExactJson(['success' => true])
            ->assertSessionMissing("operation_tokens.$token");
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $key = ['bottle_uuid' => $bottle->uuid, 'user_id' => $viewer->id];
        $this->assertDatabaseHas('reactions', $key + ['decoration_id' => $decorationId]);
        $this->assertDatabaseHas('user_items', ['user_id' => $viewer->id, 'item_id' => 2]);

        $this->postJson('/api/bottles/reactions', $input)->assertForbidden();
        $this->assertSame(1, DB::table('reactions')->where($key)->count());
    }

    public static function usableDecorations(): array
    {
        return ['no decoration' => [null], 'default decoration' => [1], 'owned decoration' => [2]];
    }

    /** 使用権限のないデコをPOST /api/bottles/reactionsへ送り、403とトークン維持を確認する。 */
    #[DataProvider('unusableDecorations')]
    public function test_rejects_unusable_decoration(int $decorationId): void
    {
        $viewer = $this->createUser();
        $author = $this->createUser();
        $this->grantItem($author, 2);
        $bottle = $this->createBottle($author);
        $this->actingAsApiUser($viewer);
        $token = $this->issueOperationToken('reaction', $bottle->uuid);

        $this->postJson('/api/bottles/reactions', ['reaction_token' => $token, 'decoration_id' => $decorationId])
            ->assertForbidden()->assertSessionHas("operation_tokens.$token");
        $this->assertDatabaseMissing('reactions', ['bottle_uuid' => $bottle->uuid]);
    }

    public static function unusableDecorations(): array
    {
        return ['another user owns it' => [2], 'missing item' => [999999], 'default ribbon' => [101]];
    }

    /** 別セッションで同一ユーザーの2回目の有効な反応を送ると、200で最初のnullが維持される。 */
    public function test_preserves_existing_reaction_from_another_session(): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->actingAsApiUser($viewer);
        $first = $this->issueOperationToken('reaction', $bottle->uuid);
        $this->postJson('/api/bottles/reactions', ['reaction_token' => $first, 'decoration_id' => null])->assertOk();

        $this->actingAsApiUser($viewer);
        $second = $this->issueOperationToken('reaction', $bottle->uuid);
        $this->assertNotSame($first, $second);
        $this->postJson('/api/bottles/reactions', ['reaction_token' => $second, 'decoration_id' => 1])
            ->assertOk()->assertExactJson(['success' => true])->assertSessionMissing("operation_tokens.$second");

        $key = ['bottle_uuid' => $bottle->uuid, 'user_id' => $viewer->id];
        $this->assertSame(1, DB::table('reactions')->where($key)->count());
        $this->assertDatabaseHas('reactions', $key + ['decoration_id' => null]);
    }

    /** トークン発行後に投稿を削除してからPOSTすると、200で反応は作成されずトークンのみ消費される。 */
    public function test_reaction_to_a_deleted_bottle_succeeds(): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->actingAsApiUser($viewer);
        $token = $this->issueOperationToken('reaction', $bottle->uuid);
        $bottle->delete();

        $this->postJson('/api/bottles/reactions', ['reaction_token' => $token, 'decoration_id' => null])
            ->assertOk()->assertExactJson(['success' => true])->assertSessionMissing("operation_tokens.$token");
        $this->assertDatabaseMissing('reactions', ['bottle_uuid' => $bottle->uuid]);
    }

    /** 他セッション・期限切れ・用途違いのトークンをPOSTすると、403で反応は作成されない。 */
    #[DataProvider('invalidContexts')]
    public function test_rejects_an_unusable_token(string $context): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->actingAsApiUser($viewer);
        $token = $context === 'wrong operation'
            ? $this->issueOperationToken('open', $bottle->uuid, 'pier')
            : $this->issueOperationToken('reaction', $bottle->uuid);
        if ($context === 'different session') {
            $this->actingAsApiUser($viewer);
        }
        if ($context === 'expired') {
            $this->travel(config('bottles.operation_token_ttl_seconds'))->seconds();
        }

        $this->postJson('/api/bottles/reactions', ['reaction_token' => $token, 'decoration_id' => null])
            ->assertForbidden();
        $this->assertDatabaseMissing('reactions', ['bottle_uuid' => $bottle->uuid]);
    }

    public static function invalidContexts(): array
    {
        return [['different session'], ['expired'], ['wrong operation']];
    }

    /** 欠落・型不正・形式不正をPOSTすると、422で反応やトークンが更新されない。 */
    #[DataProvider('invalidInputs')]
    public function test_rejects_invalid_input(array $input, string $field): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->actingAsApiUser($viewer);
        $token = $this->issueOperationToken('reaction', $bottle->uuid);
        if (($input['reaction_token'] ?? null) === 'issued') {
            $input['reaction_token'] = $token;
        }

        $this->postJson('/api/bottles/reactions', $input)->assertUnprocessable()->assertInvalid([$field])
            ->assertSessionHas("operation_tokens.$token");
        $this->assertDatabaseMissing('reactions', ['bottle_uuid' => $bottle->uuid]);
    }

    public static function invalidInputs(): array
    {
        return [
            'missing token' => [['decoration_id' => null], 'reaction_token'],
            'non-string token' => [['reaction_token' => 12, 'decoration_id' => null], 'reaction_token'],
            'non-hex token' => [['reaction_token' => str_repeat('z', 64), 'decoration_id' => null], 'reaction_token'],
            'missing decoration' => [['reaction_token' => 'issued'], 'decoration_id'],
            'numeric decoration string' => [['reaction_token' => 'issued', 'decoration_id' => '1'], 'decoration_id'],
            'blank decoration string' => [['reaction_token' => 'issued', 'decoration_id' => ' '], 'decoration_id'],
        ];
    }

    /** INSERT後に障害を発生させると、POSTは500で反応を巻き戻しトークンを保持する。 */
    public function test_rolls_back_and_preserves_token_after_a_db_failure(): void
    {
        $viewer = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->actingAsApiUser($viewer);
        $token = $this->issueOperationToken('reaction', $bottle->uuid);
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert into `reactions`')) {
                throw new RuntimeException('Injected reaction write failure');
            }
        });

        $this->postJson('/api/bottles/reactions', ['reaction_token' => $token, 'decoration_id' => 1])
            ->assertInternalServerError()->assertSessionHas("operation_tokens.$token");
        $this->assertDatabaseMissing('reactions', ['bottle_uuid' => $bottle->uuid]);
    }
}
