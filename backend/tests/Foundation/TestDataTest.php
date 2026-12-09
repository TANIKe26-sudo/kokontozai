<?php

namespace Tests\Foundation;

use App\Models\Bottle;
use App\Models\HomeState;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;

/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: CreatesTestDataの5つの公開補助メソッド。業務APIは呼ばない。
 * 入力: 空配列/明示google_sub・日時 → createUser → 一意なUserとNULL4枠。同じcreated_atをlast_sync_time既定値にする。
 * 入力: authorと任意のUUID/本文/category/リボンNULL/回収日時 → createBottle → 指定列を保存し、未指定列は既定値。
 * 入力: slot1〜4/NULLと0・5 → setHomeSlot → 対象枠だけ変更、範囲外はInvalidArgumentException。
 * 入力: 同じUser/Itemを2回 → grantItem → 1行だけ。他のUser/Itemの組は維持。
 * 入力: User/Bottle/デコIDまたはNULL → recordReaction → 指定組を保存。同じ組の再登録は1062で既存値を維持。
 * DataProvider isolatedCasesの引数contentはケース別本文。毎回同じgoogle_sub・UUIDで作成できることから試験間rollbackを検証。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class TestDataTest extends DatabaseTestCase
{
    use CreatesTestData;

    public function test_user_defaults_are_unique_and_include_an_empty_home(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00', 'Asia/Tokyo'));
        $user = $this->createUser();
        $other = $this->createUser();
        $this->assertNotSame($user->google_sub, $other->google_sub);
        $this->assertSame('2026-12-09 10:00:00', $user->created_at->format('Y-m-d H:i:s'));
        $this->assertTrue($user->created_at->equalTo($user->last_sync_time));
        $this->assertSame($user->id, $user->homeState->user_id);
        foreach (range(1, 4) as $slot) {
            $this->assertNull($user->homeState->{'slot'.$slot});
        }
        $this->assertSame(1, HomeState::whereKey($user->id)->count());
        $this->assertCount(0, $user->items);
    }

    public function test_user_dates_can_be_overridden_without_waiting(): void
    {
        $user = $this->createUser(['google_sub' => 'g05-explicit', 'created_at' => '2026-12-01 10:00:00', 'last_sync_time' => '2026-12-02 11:00:00'])->refresh();
        $this->assertSame('g05-explicit', $user->google_sub);
        $this->assertSame('2026-12-01 10:00:00', $user->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 11:00:00', $user->last_sync_time->format('Y-m-d H:i:s'));
        $sameDate = $this->createUser(['created_at' => '2026-12-03 12:00:00']);
        $this->assertTrue($sameDate->created_at->equalTo($sameDate->last_sync_time));
    }

    public function test_bottle_defaults_and_overrides_are_persisted(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00', 'Asia/Tokyo'));
        $author = $this->createUser();
        $default = $this->createBottle($author)->refresh();
        $second = $this->createBottle($author);
        $this->assertTrue(Str::isUuid($default->uuid));
        $this->assertNotSame($default->uuid, $second->uuid);
        $this->assertSame($author->id, $default->user_id);
        $this->assertSame('テスト用ボトル', $default->content);
        $this->assertSame('other', $default->category);
        $this->assertSame(101, $default->ribbon_id);
        $this->assertTrue(now()->addHours(config('bottles.return_duration_default_hours'))->equalTo($default->return_time));

        $uuid = (string) Str::uuid();
        $override = $this->createBottle($author, ['uuid' => $uuid, 'content' => '境界時刻の投稿', 'category' => 'romance', 'ribbon_id' => null, 'return_time' => '2026-12-09 10:00:00'])->refresh();
        $this->assertSame($uuid, $override->uuid);
        $this->assertSame('境界時刻の投稿', $override->content);
        $this->assertSame('romance', $override->category);
        $this->assertNull($override->ribbon_id);
        $this->assertTrue(now()->equalTo($override->return_time));
    }

    public function test_setting_and_clearing_a_slot_preserves_other_slots_and_users(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $bottles = [];
        $user->load('homeState');
        foreach (range(1, 4) as $slot) {
            $bottles[$slot] = $this->createBottle($other);
            $this->setHomeSlot($user, $slot, $bottles[$slot]->uuid);
            $this->assertSame($bottles[$slot]->uuid, $user->homeState->{'slot'.$slot});
        }
        $this->setHomeSlot($user, 2, null);
        foreach (range(1, 4) as $slot) {
            $this->assertSame($slot === 2 ? null : $bottles[$slot]->uuid, $user->homeState->{'slot'.$slot});
            $this->assertNull($other->homeState->{'slot'.$slot});
        }
    }

    public function test_invalid_slot_numbers_are_rejected_without_changes(): void
    {
        $user = $this->createUser();
        $before = $user->homeState->getAttributes();
        foreach ([0, 5] as $slot) {
            try {
                $this->setHomeSlot($user, $slot, null);
                $this->fail('Invalid slot was accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Home slot must be between 1 and 4.', $exception->getMessage());
            }
        }
        $this->assertSame($before, $user->homeState->refresh()->getAttributes());
    }

    public function test_item_grants_are_idempotent_and_scoped_to_both_keys(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $user->load('items');
        $this->grantItem($user, 2);
        $this->grantItem($user, 2);
        $this->grantItem($user, 103);
        $this->grantItem($other, 2);
        $this->assertEqualsCanonicalizing([2, 103], $user->items->modelKeys());
        $this->assertSame([2], $other->items->modelKeys());
        $this->assertSame(1, DB::table('user_items')->where(['user_id' => $user->id, 'item_id' => 2])->count());
    }

    public function test_reactions_can_represent_no_decoration_decoration_and_other_viewers(): void
    {
        $author = $this->createUser();
        $viewer = $this->createUser();
        $other = $this->createUser();
        $bottle = $this->createBottle($author);
        $second = $this->createBottle($author);
        $this->recordReaction($viewer, $bottle, null);
        $this->recordReaction($other, $bottle, 1);
        $this->recordReaction($viewer, $second, 2);

        $plain = DB::table('reactions')->where(['bottle_uuid' => $bottle->uuid, 'user_id' => $viewer->id])->first();
        $this->assertNotNull($plain);
        $this->assertNull($plain->decoration_id);
        $this->assertSame(1, (int) DB::table('reactions')->where(['bottle_uuid' => $bottle->uuid, 'user_id' => $other->id])->value('decoration_id'));
        $this->assertSame(2, (int) DB::table('reactions')->where(['bottle_uuid' => $second->uuid, 'user_id' => $viewer->id])->value('decoration_id'));
        $this->assertFalse(DB::table('reactions')->where(['bottle_uuid' => $second->uuid, 'user_id' => $other->id])->exists());
    }

    public function test_recording_a_duplicate_reaction_does_not_overwrite_the_first(): void
    {
        $user = $this->createUser();
        $bottle = $this->createBottle($this->createUser());
        $this->recordReaction($user, $bottle, null);
        try {
            $this->recordReaction($user, $bottle, 1);
            $this->fail('A duplicate reaction was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame(1062, (int) $exception->errorInfo[1]);
        }
        $rows = DB::table('reactions')->where(['bottle_uuid' => $bottle->uuid, 'user_id' => $user->id])->get();
        $this->assertCount(1, $rows);
        $this->assertNull($rows->first()->decoration_id);
    }

    #[DataProvider('isolatedCases')]
    public function test_each_case_starts_without_the_previous_fixture(string $content): void
    {
        $this->assertFalse(User::where('google_sub', 'g05-isolation')->exists());
        $this->assertFalse(Bottle::whereKey('00000000-0000-4000-8000-000000000005')->exists());
        $user = $this->createUser(['google_sub' => 'g05-isolation']);
        $bottle = $this->createBottle($user, ['uuid' => '00000000-0000-4000-8000-000000000005', 'content' => $content]);
        $this->setHomeSlot($user, 1, $bottle->uuid);
        $this->grantItem($user, 2);
        $this->recordReaction($user, $bottle, null);
        $this->assertSame($content, $bottle->refresh()->content);
    }

    public static function isolatedCases(): array
    {
        return ['first case' => ['ケース1'], 'second case' => ['ケース2']];
    }
}
