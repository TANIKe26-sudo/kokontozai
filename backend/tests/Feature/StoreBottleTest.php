<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\InteractsWithApiSession;

/** 作成 2026-12-11。投稿のHTTP試験。実行 docker compose exec app php artisan test --filter=StoreBottleTest */
class StoreBottleTest extends DatabaseTestCase
{
    use CreatesTestData;
    use InteractsWithApiSession;

    /** 140コードポイント・時間境界・利用可能なリボンをPOST /api/bottlesへ送り、201と保存列を確認する。 */
    #[DataProvider('validPosts')]
    public function test_stores_a_bottle_for_the_authenticated_user(?int $ribbonId, int $hours, string $returnTime): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->setTime(8, 30, 45, 123456));
        $user = $this->createUser();
        $otherUser = $this->createUser();
        $this->grantItem($user, 103);
        $this->actingAsApiUser($user);
        $content = str_repeat("e\u{0301}🫙", 46).'日本';
        $clientUuid = (string) Str::uuid();

        $response = $this->postJson('/api/bottles', [
            'content' => $content,
            'category' => 'work-school',
            'ribbon_id' => $ribbonId,
            'return_duration' => $hours,
            'user_id' => $otherUser->id,
            'uuid' => $clientUuid,
            'return_time' => '2030-01-01T00:00:00+09:00',
        ]);

        $uuid = $response->json('uuid');
        $response->assertCreated()->assertExactJson([
            'uuid' => $uuid,
            'return_time' => $returnTime,
        ]);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue(Str::isUuid($uuid));
        $this->assertNotSame($clientUuid, $uuid);
        $this->assertDatabaseHas('bottles', [
            'uuid' => $uuid,
            'user_id' => $user->id,
            'content' => $content,
            'category' => 'work-school',
            'ribbon_id' => $ribbonId,
            'return_time' => str_replace('T', ' ', substr($returnTime, 0, 19)),
        ]);
        $this->assertDatabaseHas('user_items', ['user_id' => $user->id, 'item_id' => 103]);
    }

    public static function validPosts(): array
    {
        return [
            'no ribbon and minimum duration' => [null, 12, '2026-12-11T20:30:45+09:00'],
            'default ribbon and maximum duration' => [101, 72, '2026-12-14T08:30:45+09:00'],
            'owned ribbon' => [103, 24, '2026-12-12T08:30:45+09:00'],
        ];
    }

    /** 必須項目・型・境界が不正なJSONをPOST /api/bottlesへ送り、422と投稿が増えないことを確認する。 */
    #[DataProvider('invalidFields')]
    public function test_rejects_invalid_input(string $field, mixed $value = null, bool $omit = false): void
    {
        $user = $this->createUser();
        $this->actingAsApiUser($user);
        $input = ['content' => '本文', 'category' => 'other', 'ribbon_id' => null, 'return_duration' => 24];
        if ($omit) {
            unset($input[$field]);
        } else {
            $input[$field] = $value;
        }

        $response = $this->postJson('/api/bottles', $input, [], JSON_PRESERVE_ZERO_FRACTION)
            ->assertUnprocessable()->assertInvalid([$field]);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertDatabaseMissing('bottles', ['user_id' => $user->id]);
    }

    public static function invalidFields(): array
    {
        return [
            'missing content' => ['content', null, true],
            'non-string content' => ['content', 1],
            'whitespace-only content' => ['content', "　\u{00A0}\t\n"],
            '141 code points' => ['content', str_repeat("e\u{0301}🫙", 47)],
            'unknown category' => ['category', 'unknown'],
            'missing ribbon' => ['ribbon_id', null, true],
            'numeric ribbon string' => ['ribbon_id', '101'],
            'empty ribbon string' => ['ribbon_id', ''],
            'below range' => ['return_duration', 11],
            'above range' => ['return_duration', 73],
            'fractional duration' => ['return_duration', 12.5],
            'float duration' => ['return_duration', 12.0],
            'numeric duration string' => ['return_duration', '12'],
            'missing duration' => ['return_duration', null, true],
        ];
    }

    /** 使用権限のない整数IDをPOST /api/bottlesへ送り、403と投稿が増えないことを確認する。 */
    #[DataProvider('unusableRibbons')]
    public function test_rejects_unusable_ribbons(int $ribbonId): void
    {
        $user = $this->createUser();
        $this->grantItem($this->createUser(), 104);
        $this->grantItem($user, 2);
        $this->actingAsApiUser($user);

        $response = $this->postJson('/api/bottles', [
            'content' => '本文', 'category' => 'other', 'ribbon_id' => $ribbonId, 'return_duration' => 24,
        ])->assertForbidden();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertDatabaseMissing('bottles', ['user_id' => $user->id]);
    }

    public static function unusableRibbons(): array
    {
        return ['another user owns it' => [104], 'missing item' => [999999], 'owned decoration' => [2]];
    }
}
