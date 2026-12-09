<?php

namespace Tests\Foundation;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\DatabaseTestCase;

/**
 * 説明追記: 2026-12-09 / 共通基盤テスト整理。
 * 対象: database/schema.sqlで準備済みのMySQLスキーマ。SQLの再適用はしない。
 * 入力→呼出し→期待: information_schemaをQuery Builder/DB::selectで読む → 7テーブル、列型・NULL・索引・13FKが仕様と一致。
 * 入力→呼出し→期待: items全行 → 固定ID・表示名・種別・デフォルト属性の23件と完全一致。
 * 入力→呼出し→期待: 重複キー/参照先なしをINSERT・UPDATE → MySQL 1062/1452。無効type/default値 → CHECK違反3819。
 * 入力→呼出し→期待: users/items/bottlesをDELETE → 対応するCASCADEまたはSET NULL。大小文字の異なるgoogle_subは別ユーザー。
 * 試験内の補助insertUser/insertGraphはモデルに依存しないDB直接準備。assertMysqlError(番号,処理)でDB例外を検査。全変更は基底がrollback。
 * 実行: Dockerのbackendで php artisan test（ホストからは docker compose exec app を前置）。
 */
class DatabaseSchemaTest extends DatabaseTestCase
{
    public function test_only_the_seven_application_tables_exist_with_innodb(): void
    {
        $rows = DB::select('SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_COLLATION AS collation
            FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME');

        $this->assertSame(['bottles', 'home_states', 'items', 'reactions', 'sessions', 'user_items', 'users'], array_column($rows, 'name'));
        foreach ($rows as $row) {
            $this->assertSame('InnoDB', $row->engine);
            $this->assertSame('utf8mb4_unicode_ci', $row->collation);
        }
        $this->assertSame('moyattou_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertSame(1, DB::connection()->transactionLevel());
    }

    public function test_columns_match_the_contract(): void
    {
        // Each entry is: MySQL type, nullable, collation (numeric/date columns: null).
        $id = ['bigint unsigned', 'NO', null];
        $optionalId = ['bigint unsigned', 'YES', null];
        $uuid = ['char(36)', 'YES', 'ascii_bin'];
        $date = ['datetime', 'NO', null];
        $expected = [
            'users' => ['id' => $id, 'google_sub' => ['varchar(255)', 'NO', 'utf8mb4_bin'], 'created_at' => $date, 'last_sync_time' => $date],
            'sessions' => [
                'id' => ['varchar(255)', 'NO', 'utf8mb4_unicode_ci'], 'user_id' => $optionalId,
                'ip_address' => ['varchar(45)', 'YES', 'utf8mb4_unicode_ci'],
                'user_agent' => ['text', 'YES', 'utf8mb4_unicode_ci'],
                'payload' => ['longtext', 'NO', 'utf8mb4_unicode_ci'], 'last_activity' => ['int', 'NO', null],
            ],
            'items' => ['id' => $id, 'name' => ['varchar(255)', 'NO', 'utf8mb4_unicode_ci'], 'type' => ['varchar(16)', 'NO', 'ascii_bin'], 'is_default' => ['tinyint unsigned', 'NO', null]],
            'bottles' => [
                'uuid' => ['char(36)', 'NO', 'ascii_bin'], 'user_id' => $id,
                'content' => ['varchar(140)', 'NO', 'utf8mb4_unicode_ci'],
                'category' => ['varchar(64)', 'NO', 'ascii_bin'], 'ribbon_id' => $optionalId, 'return_time' => $date,
            ],
            'home_states' => ['user_id' => $id, 'slot1' => $uuid, 'slot2' => $uuid, 'slot3' => $uuid, 'slot4' => $uuid],
            'user_items' => ['user_id' => $id, 'item_id' => $id],
            'reactions' => ['bottle_uuid' => ['char(36)', 'NO', 'ascii_bin'], 'user_id' => $id, 'decoration_id' => $optionalId],
        ];
        $rows = DB::select('SELECT TABLE_NAME AS tbl, COLUMN_NAME AS col, COLUMN_TYPE AS typ,
            IS_NULLABLE AS nullable, COLLATION_NAME AS collation, EXTRA AS extra, COLUMN_DEFAULT AS def
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION');
        $actual = [];
        foreach ($rows as $row) {
            $actual[$row->tbl][$row->col] = [$row->typ, $row->nullable, $row->collation];
            $this->assertSame(in_array($row->tbl, ['users', 'items'], true) && $row->col === 'id' ? 'auto_increment' : '', $row->extra);
            $this->assertSame($row->tbl === 'items' && $row->col === 'is_default' ? '0' : null, $row->def);
        }
        ksort($expected);
        $this->assertSame($expected, $actual);
    }

    public function test_primary_unique_and_lookup_indexes_match_the_contract(): void
    {
        $expected = [
            'users' => ['unique:id', 'unique:google_sub'],
            'sessions' => ['unique:id', 'index:user_id', 'index:last_activity'],
            'items' => ['unique:id'],
            'bottles' => ['unique:uuid', 'index:category,return_time', 'index:return_time', 'index:user_id,return_time', 'index:ribbon_id'],
            'home_states' => ['unique:user_id', 'index:slot1', 'index:slot2', 'index:slot3', 'index:slot4'],
            'user_items' => ['unique:user_id,item_id', 'index:item_id'],
            'reactions' => ['unique:bottle_uuid,user_id', 'index:user_id', 'index:decoration_id'],
        ];
        $primary = ['users' => 'id', 'sessions' => 'id', 'items' => 'id', 'bottles' => 'uuid', 'home_states' => 'user_id', 'user_items' => 'user_id,item_id', 'reactions' => 'bottle_uuid,user_id'];
        $rows = DB::select('SELECT TABLE_NAME AS tbl, INDEX_NAME AS name, NON_UNIQUE AS non_unique,
            GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
            GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE');
        $actual = [];
        $actualPrimary = [];
        foreach ($rows as $row) {
            $actual[$row->tbl][] = ((int) $row->non_unique === 0 ? 'unique:' : 'index:').$row->cols;
            if ($row->name === 'PRIMARY') {
                $actualPrimary[$row->tbl] = $row->cols;
            }
        }
        foreach ($expected as $table => $indexes) {
            sort($indexes);
            sort($actual[$table]);
            $this->assertSame($indexes, $actual[$table], $table);
        }
        ksort($primary);
        ksort($actualPrimary);
        $this->assertSame($primary, $actualPrimary);
    }

    public function test_all_foreign_keys_have_the_expected_targets_and_delete_rules(): void
    {
        $expected = [
            'sessions.user_id:users.id:CASCADE', 'bottles.user_id:users.id:CASCADE', 'bottles.ribbon_id:items.id:SET NULL',
            'home_states.user_id:users.id:CASCADE',
            'home_states.slot1:bottles.uuid:SET NULL', 'home_states.slot2:bottles.uuid:SET NULL',
            'home_states.slot3:bottles.uuid:SET NULL', 'home_states.slot4:bottles.uuid:SET NULL',
            'user_items.user_id:users.id:CASCADE', 'user_items.item_id:items.id:CASCADE',
            'reactions.bottle_uuid:bottles.uuid:CASCADE', 'reactions.user_id:users.id:CASCADE', 'reactions.decoration_id:items.id:SET NULL',
        ];
        $rows = DB::select('SELECT k.TABLE_NAME AS tbl, k.COLUMN_NAME AS col,
            k.REFERENCED_TABLE_NAME AS target, k.REFERENCED_COLUMN_NAME AS target_col, r.DELETE_RULE AS rule
            FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
            ON k.CONSTRAINT_SCHEMA = r.CONSTRAINT_SCHEMA AND k.TABLE_NAME = r.TABLE_NAME AND k.CONSTRAINT_NAME = r.CONSTRAINT_NAME
            WHERE k.CONSTRAINT_SCHEMA = DATABASE()');
        $actual = array_map(fn ($r) => "$r->tbl.$r->col:$r->target.$r->target_col:$r->rule", $rows);
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
    }

    public function test_all_23_initial_items_have_the_expected_names_types_and_defaults(): void
    {
        $decorations = ['ハート', 'ハグ', 'ハート(手)', '握手', '祈り', '頭爆発', 'ぴえん', '溶ける顔', '涙', '号泣', 'しょんぼり', '目', '叫び'];
        $ribbons = ['赤いリボン', '青いリボン', '緑のリボン', '黄色いリボン', '白いリボン', '黒いリボン', 'ピンクのリボン', '紫のリボン', 'オレンジのリボン', '水色のリボン'];
        $expected = [];
        foreach ($decorations as $index => $name) {
            $expected[] = [$index + 1, $name, 'decoration', $index === 0 ? 1 : 0];
        }
        foreach ($ribbons as $index => $name) {
            $expected[] = [$index + 101, $name, 'ribbon', $index < 2 ? 1 : 0];
        }
        $actual = DB::table('items')->orderBy('id')->get()->map(fn ($r) => [(int) $r->id, $r->name, $r->type, (int) $r->is_default])->all();
        $this->assertSame($expected, $actual);
    }

    public function test_google_sub_is_unique_and_case_sensitive(): void
    {
        $this->insertUser('g04-case-A');
        $this->insertUser('g04-case-a');
        $this->assertSame(2, DB::table('users')->whereIn('google_sub', ['g04-case-A', 'g04-case-a'])->count());
        $this->assertMysqlError(1062, fn () => $this->insertUser('g04-case-A'));
    }

    public function test_composite_keys_reject_duplicate_ownership_and_reactions(): void
    {
        [$author, $viewer, $uuid] = $this->insertGraph();
        $this->assertMysqlError(1062, fn () => DB::table('user_items')->insert(['user_id' => $viewer, 'item_id' => 1]));
        $this->assertMysqlError(1062, fn () => DB::table('reactions')->insert(['bottle_uuid' => $uuid, 'user_id' => $viewer, 'decoration_id' => null]));
        // Different users can own/react to the same item/bottle.
        DB::table('user_items')->insert(['user_id' => $author, 'item_id' => 1]);
        DB::table('reactions')->insert(['bottle_uuid' => $uuid, 'user_id' => $author, 'decoration_id' => null]);
        $this->assertSame(2, DB::table('reactions')->where('bottle_uuid', $uuid)->count());
    }

    public function test_foreign_keys_reject_orphans(): void
    {
        [, $viewer, $uuid] = $this->insertGraph();
        // IDs are allocated then removed, so these missing IDs cannot collide with existing rows.
        $missingUser = $this->insertUser();
        DB::table('users')->where('id', $missingUser)->delete();
        $missingItem = DB::table('items')->insertGetId(['name' => 'G04 probe', 'type' => 'ribbon']);
        DB::table('items')->where('id', $missingItem)->delete();
        $missingUuid = (string) Str::uuid();
        $cases = [
            ['sessions', 'user_id', $missingUser], ['bottles', 'user_id', $missingUser], ['bottles', 'ribbon_id', $missingItem],
            ['home_states', 'user_id', $missingUser],
            ['home_states', 'slot1', $missingUuid], ['home_states', 'slot2', $missingUuid],
            ['home_states', 'slot3', $missingUuid], ['home_states', 'slot4', $missingUuid],
            ['user_items', 'user_id', $missingUser], ['user_items', 'item_id', $missingItem],
            ['reactions', 'bottle_uuid', $missingUuid], ['reactions', 'user_id', $missingUser], ['reactions', 'decoration_id', $missingItem],
        ];
        foreach ($cases as [$table, $column, $value]) {
            $this->assertMysqlError(1452, fn () => DB::table($table)->update([$column => $value]));
        }
        $this->assertTrue(DB::table('reactions')->where('bottle_uuid', $uuid)->where('user_id', $viewer)->exists());
    }

    public function test_deleting_items_cascades_ownership_and_nulls_ribbon_and_decoration(): void
    {
        [, $viewer, $uuid] = $this->insertGraph();
        DB::table('items')->whereIn('id', [1, 101])->delete();
        $this->assertSame(0, DB::table('user_items')->where('user_id', $viewer)->count());
        $bottle = DB::table('bottles')->where('uuid', $uuid)->first();
        $reaction = DB::table('reactions')->where('bottle_uuid', $uuid)->first();
        $this->assertNotNull($bottle);
        $this->assertNotNull($reaction);
        $this->assertNull($bottle->ribbon_id);
        $this->assertNull($reaction->decoration_id);
    }

    public function test_deleting_a_bottle_nulls_all_slots_and_deletes_reactions(): void
    {
        [, $viewer, $uuid] = $this->insertGraph();
        DB::table('bottles')->where('uuid', $uuid)->delete();
        $home = DB::table('home_states')->where('user_id', $viewer)->first();
        $this->assertNotNull($home);
        foreach (['slot1', 'slot2', 'slot3', 'slot4'] as $slot) {
            $this->assertNull($home->{$slot});
        }
        $this->assertSame(0, DB::table('reactions')->where('bottle_uuid', $uuid)->count());
        $this->assertTrue(DB::table('users')->where('id', $viewer)->exists());
    }

    public function test_deleting_users_cascades_all_their_dependent_records(): void
    {
        [$author, $viewer, $uuid] = $this->insertGraph();
        DB::table('users')->where('id', $viewer)->delete();
        foreach (['sessions', 'home_states', 'user_items', 'reactions'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $viewer)->count());
        }
        $this->assertTrue(DB::table('bottles')->where('uuid', $uuid)->exists());
        DB::table('users')->where('id', $author)->delete();
        $this->assertFalse(DB::table('bottles')->where('uuid', $uuid)->exists());
    }

    public function test_nullable_columns_and_item_checks_are_enforced(): void
    {
        $user = $this->insertUser();
        DB::table('home_states')->insert(['user_id' => $user]);
        DB::table('sessions')->insert(['id' => 'g04-anonymous', 'payload' => '', 'last_activity' => 0]);
        $item = DB::table('items')->insertGetId(['name' => 'G04 default probe', 'type' => 'ribbon']);
        $this->assertSame(0, (int) DB::table('items')->where('id', $item)->value('is_default'));
        $this->assertMysqlError(3819, fn () => DB::table('items')->where('id', $item)->update(['type' => 'invalid']));
        $this->assertMysqlError(3819, fn () => DB::table('items')->where('id', $item)->update(['is_default' => 2]));
        $this->assertNull(DB::table('sessions')->where('id', 'g04-anonymous')->first()->user_id);
    }

    // G04 fixtures use only Query Builder; shared model helpers are introduced in G05.
    private function insertUser(?string $sub = null): int
    {
        return DB::table('users')->insertGetId([
            'google_sub' => $sub ?? 'g04-'.Str::uuid(),
            'created_at' => '2026-12-09 12:00:00', 'last_sync_time' => '2026-12-09 12:00:00',
        ]);
    }

    private function insertGraph(): array
    {
        $author = $this->insertUser();
        $viewer = $this->insertUser();
        $uuid = (string) Str::uuid();
        DB::table('bottles')->insert(['uuid' => $uuid, 'user_id' => $author, 'content' => '検証用 🐚', 'category' => 'other', 'ribbon_id' => 101, 'return_time' => '2026-12-10 12:00:00']);
        DB::table('home_states')->insert(['user_id' => $viewer, 'slot1' => $uuid, 'slot2' => $uuid, 'slot3' => $uuid, 'slot4' => $uuid]);
        DB::table('user_items')->insert([['user_id' => $viewer, 'item_id' => 1], ['user_id' => $viewer, 'item_id' => 101]]);
        DB::table('reactions')->insert(['bottle_uuid' => $uuid, 'user_id' => $viewer, 'decoration_id' => 1]);
        DB::table('sessions')->insert(['id' => 'g04-'.Str::uuid(), 'user_id' => $viewer, 'payload' => '', 'last_activity' => 0]);

        return [$author, $viewer, $uuid];
    }

    private function assertMysqlError(int $number, callable $operation): void
    {
        try {
            $operation();
            $this->fail('MySQL accepted data that should violate a constraint.');
        } catch (QueryException $exception) {
            $this->assertSame($number, (int) $exception->errorInfo[1]);
        }
    }
}
