<?php

namespace Tests\Feature;

use App\Models\Item;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\InteractsWithApiSession;

/**
 * 作成: 2026-12-11 / A-02。GET /api/itemsの本人所持品・既定品・応答契約を検証。
 * 入力・期待値は各テストに記載。実行: docker compose exec app php artisan test --filter=ItemsTest
 */
class ItemsTest extends DatabaseTestCase
{
    use CreatesTestData, InteractsWithApiSession;

    // 所持なし → 既定3件。公開キーと型、dataラッパーなし、no-store。
    public function test_defaults_and_response_contract(): void
    {
        $this->actingAsApiUser($this->createUser());
        $response = $this->getJson('/api/items')->assertOk();
        $this->assertSame(['decorations', 'ribbons'], array_keys($response->json()));
        $this->assertSame([1], array_column($response->json('decorations'), 'id'));
        $this->assertSame([101, 102], array_column($response->json('ribbons'), 'id'));
        foreach (array_merge($response->json('decorations'), $response->json('ribbons')) as $item) {
            $this->assertSame(['id', 'name', 'type', 'is_default'], array_keys($item));
            $this->assertIsInt($item['id']);
            $this->assertIsString($item['name']);
            $this->assertIsString($item['type']);
            $this->assertTrue($item['is_default']);
        }
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    // 本人の既定品・非既定品と他人の所持品 → 重複せず本人分だけ、種別別ID昇順。入力のuser_idを無視。
    public function test_union_is_unique_sorted_and_scoped_to_authenticated_user(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        foreach ([103, 3, 2, 1, 101] as $id) {
            $this->grantItem($user, $id);
        }
        $this->grantItem($other, 4);
        $this->grantItem($other, 104);
        $this->actingAsApiUser($user);
        $before = Item::count();
        $response = $this->getJson('/api/items?user_id='.$other->id)->assertOk();
        $this->assertSame([1, 2, 3], array_column($response->json('decorations'), 'id'));
        $this->assertSame([101, 102, 103], array_column($response->json('ribbons'), 'id'));
        $this->assertFalse($response->json('decorations.1.is_default'));
        $this->assertSame($before, Item::count());
        $this->assertDatabaseCount('user_items', 7);
    }

    // 各種別の既定品を試験transaction内で解除 → 空種別を[]で返す。
    public function test_empty_categories_are_arrays(): void
    {
        $this->actingAsApiUser($this->createUser());
        Item::query()->where('type', 'ribbon')->update(['is_default' => false]);
        $this->getJson('/api/items')->assertOk()->assertJsonPath('ribbons', []);
        Item::query()->where('type', 'decoration')->update(['is_default' => false]);
        $this->getJson('/api/items')->assertOk()->assertExactJson(['decorations' => [], 'ribbons' => []]);
    }

    // 未認証 → 403、キャッシュ不可。
    public function test_guest_is_forbidden(): void
    {
        $response = $this->getJson('/api/items')->assertForbidden();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }
}
