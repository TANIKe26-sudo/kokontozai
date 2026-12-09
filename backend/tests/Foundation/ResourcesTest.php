<?php

namespace Tests\Foundation;

use App\Http\Resources\BottleResource;
use App\Http\Resources\ItemResource;
use App\Models\Bottle;
use App\Models\Item;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;

/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: BottleResourceとItemResourceのAPI公開形式。モデルの準備はCreatesTestDataを使用。
 * 入力: 関連読込済みBottle、ribbon_id=NULL、UTC日時 → resolve()/response() → 公開5項目のみ、整数/NULL、日時+09:00、dataラッパーなし。
 * 期待: 整形中のDB問い合わせなし、元の属性・日時は不変。利用者情報と関連オブジェクトを出力しない。
 * DataProvider itemsの引数は(id,name,type,is_default)。Itemを読みResourceへ渡し、4項目とPHP/JSONの型を完全比較。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class ResourcesTest extends DatabaseTestCase
{
    use CreatesTestData;

    public function test_bottle_exposes_only_public_fields_without_queries_or_a_wrapper(): void
    {
        $bottle = $this->createBottle($this->createUser(), ['content' => '本文 🐚', 'return_time' => '2026-12-10 12:34:56'])->refresh()->load(['user', 'ribbon']);
        $before = $bottle->getAttributes();
        $expected = ['uuid' => $bottle->uuid, 'content' => '本文 🐚', 'category' => 'other', 'ribbon_id' => 101, 'return_time' => '2026-12-10T12:34:56+09:00'];

        DB::connection()->enableQueryLog();
        DB::connection()->flushQueryLog();
        try {
            $resource = new BottleResource($bottle);
            $this->assertSame($expected, $resource->resolve());
            $this->assertSame($expected, $resource->response()->getData(true));
            $this->assertSame([], DB::connection()->getQueryLog());
            $this->assertSame($before, $bottle->getAttributes());
        } finally {
            DB::connection()->disableQueryLog();
        }
    }

    public function test_bottle_keeps_a_missing_ribbon_as_json_null(): void
    {
        $bottle = $this->createBottle($this->createUser(), ['ribbon_id' => null]);
        $json = (new BottleResource($bottle))->response()->getData(true);
        $this->assertArrayHasKey('ribbon_id', $json);
        $this->assertNull($json['ribbon_id']);
        $this->assertSame(['uuid', 'content', 'category', 'ribbon_id', 'return_time'], array_keys($json));
    }

    public function test_datetime_is_converted_to_japan_time_without_mutating_the_source(): void
    {
        $time = Carbon::parse('2026-12-09T03:04:05+00:00');
        $bottle = new Bottle;
        $bottle->setRawAttributes(['uuid' => '00000000-0000-4000-8000-000000000006', 'content' => '日時', 'category' => 'other', 'ribbon_id' => null, 'return_time' => $time]);
        $this->assertSame('2026-12-09T12:04:05+09:00', (new BottleResource($bottle))->resolve()['return_time']);
        $this->assertSame('2026-12-09T03:04:05+00:00', $time->format(DATE_RFC3339));
    }

    #[DataProvider('items')]
    public function test_item_returns_integer_id_boolean_default_and_no_internal_data(int $id, string $name, string $type, bool $default): void
    {
        $item = Item::findOrFail($id);
        $this->grantItem($this->createUser(), $id);
        $item->load('users');
        $expected = ['id' => $id, 'name' => $name, 'type' => $type, 'is_default' => $default];
        $resource = new ItemResource($item);
        $this->assertSame($expected, $resource->resolve());
        $this->assertSame($expected, $resource->response()->getData(true));
    }

    public static function items(): array
    {
        return [
            'default decoration' => [1, 'ハート', 'decoration', true],
            'earned decoration' => [2, 'ハグ', 'decoration', false],
            'default ribbon' => [102, '青いリボン', 'ribbon', true],
        ];
    }
}
