<?php

namespace Tests\Support;

use App\Models\Bottle;
use App\Models\HomeState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Test fixtures for DatabaseTestCase; no business APIs or services are called. */
/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 用途: DatabaseTestCaseを継承した試験でuseするデータ準備用trait。モデルとDBだけを呼び、業務API/抽選/認可は実行しない。
 * 返却したUser/BottleをAPIセッション補助やServiceの試験入力に渡す。作成データはDatabaseTestCaseが終了時に巻き戻す。
 * 実行例: $user=$this->createUser(); $bottle=$this->createBottle($user,['ribbon_id'=>null]);
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
trait CreatesTestData
{
    /** 入力: google_sub/created_at/last_sync_timeの上書き配列。User::createとhomeState()->createを呼び、空4枠付きUserを返す。 */
    public function createUser(array $attributes = []): User
    {
        return DB::transaction(function () use ($attributes) {
            $createdAt = $attributes['created_at'] ?? now()->startOfSecond();
            $user = User::query()->create(array_replace([
                'google_sub' => 'test-'.Str::uuid(),
                'created_at' => $createdAt,
                'last_sync_time' => $createdAt,
            ], $attributes));
            $user->homeState()->create(['slot1' => null, 'slot2' => null, 'slot3' => null, 'slot4' => null]);

            return $user;
        });
    }

    /** 入力: 保存済み投稿者と投稿列の上書き配列。Bottle::createを呼び、UUID・other・赤リボン・既定24時間後を補完したBottleを返す。 */
    public function createBottle(User $author, array $attributes = []): Bottle
    {
        return Bottle::query()->create(array_replace([
            'uuid' => (string) Str::uuid(),
            'user_id' => $author->getKey(),
            'content' => 'テスト用ボトル',
            'category' => 'other',
            'ribbon_id' => 101,
            'return_time' => now()->startOfSecond()->addHours(config('bottles.return_duration_default_hours')),
        ], $attributes));
    }

    /** 入力: User、枠1〜4、存在するBottle UUIDまたはnull。HomeStateの指定列だけを更新。範囲外は例外。戻り値なし。 */
    public function setHomeSlot(User $user, int $slot, ?string $uuid): void
    {
        if ($slot < 1 || $slot > 4) {
            throw new InvalidArgumentException('Home slot must be between 1 and 4.');
        }

        HomeState::query()->findOrFail($user->getKey())->update(['slot'.$slot => $uuid]);
        $user->unsetRelation('homeState');
    }

    /** 入力: Userと既存Item ID。Query Builderで複合キーを確認・挿入し、再呼出しでも重複させない。直列試験用、戻り値なし。 */
    public function grantItem(User $user, int $itemId): void
    {
        $key = ['user_id' => $user->getKey(), 'item_id' => $itemId];

        if (! DB::table('user_items')->where($key)->exists()) {
            DB::table('user_items')->insert($key);
        }

        $user->unsetRelation('items');
    }

    /** 入力: 反応者・対象Bottle・デコIDまたはnull。reactionsへ直接INSERT。同じ組はDB重複例外となり上書きしない。戻り値なし。 */
    public function recordReaction(User $user, Bottle $bottle, ?int $decorationId): void
    {
        DB::table('reactions')->insert([
            'bottle_uuid' => $bottle->getKey(),
            'user_id' => $user->getKey(),
            'decoration_id' => $decorationId,
        ]);
    }
}
