# 担当C：ホーム・桟橋・回収 作業手順書

作成: 2026年12月10日。担当者: メンバーC（実名は割当時に記入）。
[分担一覧](./バックエンド分担一覧.md)の着手条件を満たしC-01から進む。Aの認証やBの投稿・開封・反応APIは前提にしない。パスはbackend基準。

## C-01 Requestと回収認可

新規: app/Http/Requests/SyncHomeRequest.php、CollectBottleRequest.php、app/Policies/BottlePolicy.php。

入力検証:
- categories: 省略・nullは全カテゴリー、[]は新規受信なし。配列要素はconfig('bottles.categories')の文字列、重複不可。型・値・重複不正は422。
- collect_token: 必須、64文字の16進文字列。権限の存在・用途・期限は実Serviceで確認。
- Requestのauthorizeに全拒否のひな形を残さない。認証は既存ルートを利用する。

BottlePolicyは認証済みUserとBottle・判定時刻から「本人の投稿、return_time <= now」を確認する。判定と削除の間で状態が変わらないよう、回収Serviceのtransaction内で取得した対象を使う。

完了条件: 読込み可能で、後続機能に接続できる。検証結果はC-03・C-04のHTTPテストで確定する。

## C-02 桟橋取得

新規: app/Services/PierBottleService.php、tests/Feature/PierBottlesTest.php。
変更: app/Http/Controllers/Api/PierController.phpのindex。

処理: return_time > now、自分以外の投稿で、本人のデコなし反応がないものをランダムに最大4件・重複なしで取得する。カテゴリーでは絞らない。各件にissue('open', uuid, 'pier', null)で権限を付ける。
出力: POST /api/pier/bottles、入力{} → 200 {bottles:[{bottle: BottleResource, open_token}]}。

準備: DatabaseTestCase + CreatesTestData + InteractsWithApiSession。createUser、createBottle、recordReaction($viewer, $bottle, null/2)を使う。未所持デコでも抽出条件試験の状態を直接作成できるためBの反応APIは呼ばない。

| ケース | 期待結果 |
| --- | --- |
| 候補0／1〜3／5件以上 | 0／候補数／4件、UUID重複なし |
| 自分の投稿・期限と同時刻・過去 | 候補から除外 |
| 本人デコなし反応 | 除外 |
| 本人デコ付き・他人デコなし・反応なし | この理由では除外しない |
| 同一セッションで同じ候補を再提示 | 未消費・有効openを再利用、期限延長なし |
| 以前のopen消費後に再提示 | 新しいopen発行 |
| 未認証 | 403 |

ランダムの並び順を固定の期待値にしない。返る集合の条件・件数・重複なしを検証する。

確認: docker compose exec app php artisan test --filter=PierBottlesTest
完了条件: 全ケース成功。

## C-03 回収

新規: app/Services/BottleCollectionService.php、tests/Feature/CollectBottleTest.php。
変更: app/Http/Controllers/Api/HomeController.phpのcollect。

入力: {collect_token}。
処理: resolve('collect', token) → transactionで対象Bottleをロック → BottlePolicyで所有者・期限を確認 → 物理削除 → commit後consume。
出力: POST /api/home/bottles/collect → 200 {"success":true}。対象なし・他人・期限前・消費済みは403。

準備: createBottle($owner, ['return_time'=>固定時刻以前])、他UserのsetHomeSlot、recordReactionで関連行を用意。actingAsApiUser($owner)後issueOperationToken('collect', uuid, 'home', null)。ホーム同期を呼ばない。

| ケース | 期待結果 |
| --- | --- |
| 本人かつ期限と同時刻／過去 | 200、Bottle削除、関連枠SET NULL、反応CASCADE |
| 他人の投稿／期限前 | 403、投稿・関連行・トークン維持 |
| 発行後に別操作で削除済み | 403 |
| 同じtoken再送／期限切れ／別セッション | 403 |
| 不正形式 | 422 |
| DB失敗 | rollback、トークン未消費 |

確認: docker compose exec app php artisan test --filter=CollectBottleTest
完了条件: 全ケース成功。回収は反応と異なり「削除済み200」にしない。

## C-04 ホーム同期

新規: app/Services/HomeSyncService.php、tests/Feature/HomeSyncTest.php。
変更: HomeController.phpのsync。

入力: {categories?: string[]またはnull}。
処理:
1. 判定用nowを固定し、transactionでusers → home_statesをロックして最新のlast_sync_time・4枠を読む。
2. UTC Unix秒でfloor(now/1800) - floor(last_sync_time/1800)を計算。経過境界数と空枠数の小さい方を新規受信上限とする。
3. 未来のreturn_time、自分以外、現在枠と重複なし、カテゴリー条件一致、本人のデコなし反応なし、を満たす候補から抽出する。空き枠の番号順に格納する。
4. 候補不足・満杯・categories=[]でもlast_sync_timeを更新。既存枠をカテゴリー変更や反応状態だけで削除しない。
5. 現在枠の投稿と、本人のreturn_time <= nowの未回収投稿を取得する。回収対象のreactionsはdecoration_idがNULLでない行を1行ずつ返す。同じデコの複数人の反応をまとめない。
6. DB確定後、表示枠へissue('open', uuid, 'home', 1〜4)、回収対象へissue('collect', uuid, 'home', null)を行う。

出力: POST /api/home/sync → 200 {slots, returnable_bottles, server_time, next_arrival_at}。
slotsは長さ4・枠順で各要素がnullまたは{bottle, open_token}。returnable_bottlesは{bottle, reactions:[{decoration_id}], collect_token}の配列。時刻は+09:00のRFC 3339、next_arrival_atは次の共通30分境界。Resourceで内部ユーザー情報を追加しない。

準備: createUser(['last_sync_time'=>固定日時])、createBottle、setHomeSlot、recordReaction。時刻を固定して各テスト終了後に戻す。C-02のAPIやBのAPIをテスト準備に使わない。

| ケース | 期待結果 |
| --- | --- |
| 同じ30分区間／境界直前・到達 | 新規受信0／経過境界に応じる |
| 複数境界経過 | 経過数と空き枠の小さい方まで |
| 満杯・候補不足 | 既存枠維持、空枠順に候補数だけ、last_sync_time更新 |
| categories省略・null・[]・部分指定 | 全種／全種／新規0／指定種のみ |
| 自分・期限切れ・既存枠・本人デコなし | 新規抽出から除外 |
| デコ付き本人反応・他人反応 | この理由では除外しない |
| 同じ枠の再提示 | 有効openを再利用し期限延長なし |
| 期限到達の本人投稿 | 回収対象に含まれ、回収するまで繰り返し提示 |
| 装飾反応が同じIDで2人／デコなし | 同じIDを2行返す／NULLは表示しない |
| 入力不正・未認証 | 422・403、失敗時DB更新なし |
| DB更新途中の失敗 | 枠とlast_sync_timeをrollback、新規権限を確定しない |

確認: docker compose exec app php artisan test --filter=HomeSyncTest
完了条件: 全ケース成功。別セッション間の同期・開封競合は結合手順でも確認する。

## C-05 個別完了

```powershell
docker compose exec app php artisan test --filter='PierBottlesTest|CollectBottleTest|HomeSyncTest'
docker compose exec app php artisan test
docker compose exec app php artisan route:list
git diff --check
```

担当3アクションの501解消、全テスト成功、JSON型・no-store維持、他担当ファイルの変更なしを確認。テストへ目的・入力・呼出先・期待値をコメントし、PRに結果を記載する。[結合確認](./バックエンド結合確認手順書.md)以外でBの開封・反応完成を待つ必要はない。
