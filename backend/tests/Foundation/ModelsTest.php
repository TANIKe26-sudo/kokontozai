<?php

namespace Tests\Foundation;

use App\Models\Bottle;
use App\Models\HomeState;
use App\Models\Item;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\DatabaseTestCase;

/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: User/HomeState/Bottle/Itemの保存・型変換と全リレーション。共通データ作成traitとは独立にモデルを準備。
 * 入力: 一意なgoogle_sub、明示日時、UUID、ID101のリボン → create/save/refresh/find → 主キー・日時・NULL・整数を保持。
 * 入力: 利用者2人、別々の投稿・4枠 → user/homeState/bottles/slot1Bottle〜4/ribbon → 関連先が正しく他人の行を混ぜない。
 * 入力: user_itemsに複合キーで所持を挿入 → User::items/Item::users → 双方向一致、余分なpivot日時なし。
 * 呼出し: 認証providerのretrieveById → 同じUser。Itemのis_default更新 → bool。全モデルは不要な日時列を書かない。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class ModelsTest extends DatabaseTestCase
{
    public function test_user_supports_authentication_and_explicit_dates_without_extra_columns(): void
    {
        $user = $this->insertUser()->refresh();
        $this->assertInstanceOf(Authenticatable::class, $user);
        $this->assertIsInt($user->id);
        $this->assertSame($user->id, $user->getAuthIdentifier());
        $this->assertTrue(Auth::guard('web')->getProvider()->retrieveById($user->id)->is($user));
        $this->assertInstanceOf(CarbonInterface::class, $user->created_at);
        $this->assertInstanceOf(CarbonInterface::class, $user->last_sync_time);
        $this->assertSame('2026-12-09 12:00:00+09:00', $user->created_at->format('Y-m-d H:i:sP'));

        $user->last_sync_time = '2026-12-09 12:30:00';
        $user->setRememberToken('unused');
        $user->save();
        $user->refresh();
        $this->assertSame('2026-12-09 12:30:00', $user->last_sync_time->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-09 12:00:00', $user->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('', $user->getRememberTokenName());
        $this->assertArrayNotHasKey('remember_token', $user->getAttributes());
        $this->assertArrayNotHasKey('updated_at', $user->getAttributes());
    }

    public function test_user_relations_return_only_their_home_and_bottles(): void
    {
        $user = $this->insertUser();
        $other = $this->insertUser();
        $home = HomeState::query()->create(['user_id' => $user->id]);
        HomeState::query()->create(['user_id' => $other->id]);
        $bottle = $this->insertBottle($user);
        $this->insertBottle($other);

        $user->load(['homeState.user', 'bottles.user']);
        $this->assertTrue($user->homeState->is($home));
        $this->assertTrue($user->homeState->user->is($user));
        $this->assertSame([$bottle->uuid], $user->bottles->modelKeys());
        $this->assertTrue($user->bottles->first()->user->is($user));
    }

    public function test_home_uses_user_id_and_resolves_each_slot_independently(): void
    {
        $user = $this->insertUser();
        $other = $this->insertUser();
        $home = HomeState::query()->create(['user_id' => $user->id])->refresh();
        $otherHome = HomeState::query()->create(['user_id' => $other->id]);
        $this->assertSame('user_id', $home->getKeyName());
        $this->assertSame($user->id, $home->getKey());
        $this->assertFalse($home->getIncrementing());
        $this->assertSame('int', $home->getKeyType());

        $bottles = [];
        foreach (range(1, 4) as $slot) {
            $this->assertNull($home->{'slot'.$slot.'Bottle'});
            $bottles[$slot] = $this->insertBottle($other);
            $home->{'slot'.$slot} = $bottles[$slot]->uuid;
        }
        $home->save();
        $home = HomeState::with(['slot1Bottle', 'slot2Bottle', 'slot3Bottle', 'slot4Bottle'])->findOrFail($user->id);
        foreach ($bottles as $slot => $bottle) {
            $this->assertTrue($home->{'slot'.$slot.'Bottle'}->is($bottle));
            $this->assertNull($otherHome->refresh()->{'slot'.$slot});
        }
        $home->update(['slot2' => null]);
        $home->refresh();
        $this->assertNull($home->slot2Bottle);
        $this->assertSame($bottles[1]->uuid, $home->slot1);
    }

    public function test_bottle_preserves_uuid_dates_and_nullable_ribbon_on_save(): void
    {
        $author = $this->insertUser();
        $bottle = $this->insertBottle($author)->refresh();
        $other = $this->insertBottle($author);
        $uuid = $bottle->uuid;
        $this->assertTrue(Str::isUuid($uuid));
        $this->assertSame('uuid', $bottle->getKeyName());
        $this->assertSame('string', $bottle->getKeyType());
        $this->assertFalse($bottle->getIncrementing());
        $this->assertSame($author->id, $bottle->user_id);
        $this->assertSame(101, $bottle->ribbon_id);
        $this->assertTrue($bottle->user->is($author));
        $this->assertTrue($bottle->ribbon->is(Item::findOrFail(101)));
        $this->assertInstanceOf(CarbonInterface::class, $bottle->return_time);
        $this->assertSame('2026-12-10 12:00:00+09:00', $bottle->return_time->format('Y-m-d H:i:sP'));

        $bottle->update(['content' => '更新した本文 🐚', 'ribbon_id' => null]);
        $bottle = Bottle::findOrFail($uuid);
        $this->assertSame($uuid, $bottle->getKey());
        $this->assertSame('更新した本文 🐚', $bottle->content);
        $this->assertNull($bottle->ribbon_id);
        $this->assertNull($bottle->ribbon);
        $this->assertSame('モデル検証', $other->refresh()->content);
    }

    public function test_item_ownership_relations_work_in_both_directions_without_pivot_dates(): void
    {
        $user = $this->insertUser();
        $other = $this->insertUser();
        DB::table('user_items')->insert([
            ['user_id' => $user->id, 'item_id' => 2],
            ['user_id' => $other->id, 'item_id' => 2],
            ['user_id' => $other->id, 'item_id' => 103],
        ]);
        $user->load('items.users');
        $this->assertSame([2], $user->items->modelKeys());
        $this->assertEqualsCanonicalizing([$user->id, $other->id], $user->items->first()->users->modelKeys());
        $this->assertSame([$other->id], Item::findOrFail(103)->users->modelKeys());
        $this->assertCount(0, Item::findOrFail(1)->users);
        $this->assertEqualsCanonicalizing(['user_id', 'item_id'], array_keys($user->items->first()->pivot->getAttributes()));
    }

    public function test_item_casts_and_all_models_save_without_automatic_timestamps(): void
    {
        $item = Item::query()->create(['name' => '検証用リボン', 'type' => 'ribbon', 'is_default' => false])->refresh();
        $this->assertIsInt($item->id);
        $this->assertFalse($item->is_default);
        $item->update(['is_default' => true]);
        $this->assertTrue($item->refresh()->is_default);
        $this->assertTrue(Item::findOrFail(1)->is_default);
        $this->assertFalse(Item::findOrFail(2)->is_default);
        foreach ([new User, new HomeState, new Bottle, $item] as $model) {
            $this->assertFalse($model->usesTimestamps());
        }
    }

    private function insertUser(): User
    {
        return User::query()->create(['google_sub' => 'model-'.Str::uuid(), 'created_at' => '2026-12-09 12:00:00', 'last_sync_time' => '2026-12-09 12:00:00']);
    }

    private function insertBottle(User $user): Bottle
    {
        return Bottle::query()->create(['uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'content' => 'モデル検証', 'category' => 'other', 'ribbon_id' => 101, 'return_time' => '2026-12-10 12:00:00']);
    }
}
