# 担当B：投稿・開封・リアクション 作業手順書

作成: 2026年12月10日。担当者: メンバーB（実名は割当時に記入）。
[分担一覧](./バックエンド分担一覧.md)の着手条件を満たしてB-01から進む。AのGoogle認証やCの提示APIは前提にしない。パスはbackend基準。

## B-01 入力検証とアイテム使用権限

新規: app/Http/Requests/StoreBottleRequest.php、OpenBottleRequest.php、ReactToBottleRequest.php、app/Policies/ItemPolicy.php。

Requestは形式、Policyは使用権限を判定する。Form Requestのauthorizeで全要求を拒否する初期ひな形を残さない。認証は既存ルートを使う。

| 入力 | 検証 |
| --- | --- |
| content | 必須文字列、空白だけを拒否、Unicodeコードポイントで最大140文字 |
| category | config('bottles.categories')のいずれか |
| ribbon_id / decoration_id | キー必須、nullまたは整数 |
| return_duration | 必須整数、12〜72 |
| open_token / reaction_token | 必須文字列、64文字の16進形式。実在・用途・期限は実Serviceで検証 |

ItemPolicyはUser・対象Item・要求種別から、種別一致かつ既定品または本人所持を判定する。nullは「選択なし」として呼出側で許可。整数でも存在しないID・種別違い・未所持は403。所持品は消費しない。

確認準備: createUser()、grantItem($user, 2/103)。他人だけの所持品も用意。B-02〜B-04のHTTPテスト内でこの検証を実際に通す。Policyを通らない仮の成功Controllerは追加しない。

完了条件: Request・Policyが読み込め、後続の担当内Serviceから呼び出せる。機能への接続後に検証を完了する。

## B-02 投稿

新規: app/Services/BottleStoreService.php、tests/Feature/StoreBottleTest.php。
変更: app/Http/Controllers/Api/BottleController.phpのstore。

入力: 認証済みUserとStoreBottleRequestの検証済み入力。
処理: ItemPolicyでリボン使用権限を確認。UUIDと現在時刻＋指定時間のreturn_timeをサーバーで生成し、本人の投稿として保存。
出力: POST /api/bottles → 201 {uuid, return_time}。日本時間RFC 3339、余分なキー・dataなし。

テストはDatabaseTestCaseとCreatesTestData・InteractsWithApiSessionで認証状態を作る。時刻を固定し、本文140/141文字、空白のみ、category不正、時間12/72と範囲外・小数・欠落、IDのnull・既定・本人所持・他人所持・不存在・種別違いを用意する。形式不正422、使用不可403、成功時のDB各列・投稿者・回収時刻を確認。失敗時に投稿が増えないことも確認する。

確認: docker compose exec app php artisan test --filter=StoreBottleTest
完了条件: 正常201と上記の境界・異常が成功。

## B-03 リアクション

新規: app/Services/BottleReactionService.php、tests/Feature/ReactionTest.php。
変更: BottleController.phpのreact。

入力: {reaction_token, decoration_id}。
処理: 実OperationTokenService.resolve('reaction', token)でUUID取得 → デコ使用権限確認 → transactionで対象ボトルをロック → 存在すれば反応登録 → commit後consume。NULLデコも行として登録。同じ投稿・Userの反応が既存なら先の値を維持。投稿削除済みは200成功だが、無関係なDB例外は伝播。
出力: POST /api/bottles/reactions → 200 {"success":true}。

準備例: createUser()で投稿者・閲覧者、createBottle($author)、actingAsApiUser($viewer)、issueOperationToken('reaction', $bottle->uuid)。開封APIは呼ばない。

| 状態・入力 | 期待結果 |
| --- | --- |
| デコnull／使用可能なデコ | reactionsに期待値1件、成功後トークン消費 |
| 未所持・不存在・ribbon ID | 403、DBとトークンを維持 |
| 既存反応＋別の有効reaction | 200、既存値を上書きしない |
| 発行後にBottleを削除 | 200、反応行なし、トークン消費 |
| 消費済み・別セッション・期限切れ | 403 |
| 入力不足・型不正 | 422 |
| 更新中のDB失敗 | rollback、成功応答なし、トークン未消費 |

別の有効トークンは別セッションで用意するか、発行・消費を実Serviceで行って準備し、同じ文脈へのissue連打で別値になると仮定しない。

確認: docker compose exec app php artisan test --filter=ReactionTest
完了条件: 全ケース成功。重複・削除済み正常系と、その他の失敗を区別できる。

## B-04 開封・抽選

新規: app/Services/BottleOpeningService.php、tests/Feature/OpenBottleTest.php。
変更: BottleController.phpのopen。

入力: {open_token}。
処理:
1. 実Serviceでopenをresolveする。投稿の存否や現在枠だけを根拠に有効トークンを拒否しない。
2. transactionでusers → home_statesの順に必要な行をロック。ホーム由来なら提示されたslotの現在UUIDが一致する場合だけNULLにする。不一致時は現在の別投稿を消さない。
3. 20%の抽選を1回。候補は全非既定アイテム（既所持も含む）。新規取得だけuser_itemsへ登録。
4. commit後openをconsumeし、reactionをissue('reaction', uuid)。既存の有効reactionは再利用する。
5. 200 {acquired_item: ItemResourceまたはnull, reaction_token}を返す。

有効な提示後に投稿が削除された場合、別セッションで開封され枠が変わった場合も通常の抽選を行う。桟橋由来ならホーム枠を変更しない。

準備: createBottle、setHomeSlot($viewer, 2, $bottle->uuid)、actingAsApiUser、issueOperationToken('open', uuid, 'home', 2)。桟橋はsource='pier', slot=null。CのAPIは不要。

| ケース | 期待結果 |
| --- | --- |
| ホーム同一枠・同一UUID | その枠だけNULL |
| ホーム枠が空／別UUID | 現在枠を維持、開封成功 |
| 桟橋由来 | 全ホーム枠を維持 |
| 新規品当選 | 所持1件追加、Itemを返す |
| 既所持当選・落選・候補なし | acquired_item=null、重複登録なし |
| 投稿が削除済み | 抽選・reaction発行は正常 |
| 同じopen再送／期限切れ／用途違い | 403、再抽選なし |
| DB失敗 | 枠・所持をrollback、open未消費 |

抽選テストは多数回実行の統計判定にしない。担当Serviceの乱数取得を差し替え可能にし、境界・当選品をテストで固定する。DB・権限・更新処理そのものは置換しない。必要な専用補助はBの管理範囲に置き、共通Providerを編集しない。

確認: docker compose exec app php artisan test --filter=OpenBottleTest
完了条件: 全ケース成功。別セッション並行処理は結合時にも確認する。

## B-05 個別完了

```powershell
docker compose exec app php artisan test --filter='StoreBottleTest|ReactionTest|OpenBottleTest'
docker compose exec app php artisan test
docker compose exec app php artisan route:list
git diff --check
```

全テスト成功、担当3アクションの501解消、JSON型・no-store維持、他担当ファイルの変更なしを確認。各試験のコメントに入力・呼出先・期待値を明記する。PRには変更範囲・試験結果・未解決事項を記載する。A・CのAPIを使う最終フローは[結合確認](./バックエンド結合確認手順書.md)で実施する。
