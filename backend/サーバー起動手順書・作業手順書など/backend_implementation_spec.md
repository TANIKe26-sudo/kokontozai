# もやっ島 バックエンド実装仕様書

実装とテストを進める階層、各ファイルの呼び出し元と完成前提は、[依存関係・実装順序](./backend_implementation_order.md) を参照する。

対象は、デモ機から利用する PHP 8.2 / Laravel 12 の JSON API。フロントは別プロジェクトの `もやっ島/frontend/` をビルドして配信する。SPAとAPIは登録可能ドメインから異なる。画面をまたいだ操作は同一のAPIセッションで処理する。

[画面別API・DB設計](./bottle_app_api_db_design.md) を業務ルール・カラム定義の原典とする。[directory.txt](./directory.txt) は当初の構成案。本書は実装するファイル、機能間の連携、デモの設定値、受入条件を定める。以下の実装パスは、別フォルダの「もやっ島/backend」直下を起点とする。これらの設計資料は「もやっ島　バックエンド」に置く。

## 1. 機能の構成と連携

| 機能 | 対応API | 実装内容 | 他の機能との接続 |
| --- | --- | --- | --- |
| 認証・通信準備 | A01〜A03 | Googleログイン、CORS、セッション、CSRF初期化 | 全画面のAPIが同じ認証済みセッションを使う |
| ホーム・桟橋・回収 | A04・A05・A09 | ホーム同期、桟橋の抽出、投稿者による回収 | 提示時に開封権限・回収権限を発行する |
| 投稿・開封・所持品 | A06・A07・A08・A10 | 投稿、開封時の抽選、海に流す操作、アイテム使用可否、マスター | 提示済みの開封権限を検証し、リアクション権限へつなぐ |

操作権限は共通のOperationTokenServiceで発行・検証・消費する。ホームと桟橋の取得APIはそれぞれの抽出条件を扱い、開封・抽選・リアクションは共通APIで処理する。機能を通して確認する流れは「認証 → 投稿 → 提示 → 開封・反応 → 回収」とする。

## 2. ファイル配置と役割

各ファイルの右側に役割または扱う入力を示す。Laravel標準の起動ファイル等は生成された配置を使う。

```text
もやっ島/backend/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Auth/GoogleLoginController.php  redirect / callback
│   │   │   └── Api/
│   │   │       ├── CsrfTokenController.php    __invoke
│   │   │       ├── HomeController.php         sync / collect
│   │   │       ├── PierController.php         index
│   │   │       ├── BottleController.php       store / open / react
│   │   │       └── ItemController.php         index
│   │   ├── Requests/
│   │   │   ├── SyncHomeRequest.php            nullable categories
│   │   │   ├── CollectBottleRequest.php       collect_token
│   │   │   ├── StoreBottleRequest.php         content / category / ribbon_id / return_duration
│   │   │   ├── OpenBottleRequest.php          open_token
│   │   │   └── ReactToBottleRequest.php       reaction_token / decoration_id
│   │   ├── Resources/
│   │   │   ├── BottleResource.php             A04・A05のボトル詳細
│   │   │   └── ItemResource.php               A06・A10のアイテム詳細
│   │   └── Middleware/NoStore.php             利用者固有の応答にno-storeを付与
│   ├── Models/
│   │   ├── User.php                           webガードの認証主体
│   │   ├── HomeState.php                      ユーザーの固定4枠
│   │   ├── Bottle.php                         UUID主キー、return_time・投稿者による抽出条件
│   │   └── Item.php                           全員または所持者が使用できるアイテム
│   ├── Services/
│   │   ├── OperationTokenService.php          第6節のセッション権限
│   │   ├── HomeSyncService.php                30分到着境界の計算・割当・回収対象の提示
│   │   ├── PierBottleService.php              最大4件を抽出し提示
│   │   ├── BottleCollectionService.php        投稿者の確認後に削除
│   │   ├── BottleOpeningService.php           開封・抽選・該当枠の解放
│   │   └── BottleReactionService.php          ボトルとユーザーの組に反応を登録
│   └── Policies/
│       ├── BottlePolicy.php                   投稿者・回収時刻を検査
│       └── ItemPolicy.php                     指定の種別と使用権限を検査
├── bootstrap/app.php                          ルート読込、CORS、API例外のJSON化
├── config/
│   ├── auth.php / session.php / cache.php     webガード、DBセッション、ロック
│   ├── cors.php / services.php                単一のフロントOrigin、Google OAuth
│   └── bottles.php                            第7節の業務設定
├── database/
│   └── schema.sql                             7テーブルのDDLとitems初期データ
├── routes/
│   ├── web.php                                A01・A02、APIルート群の読込
│   └── api.php                                A03〜A10のURIとControllerの対応
├── tests/
│   ├── Feature/
│   │   ├── GoogleLoginTest.php / CrossSiteSessionTest.php
│   │   ├── HomeSyncTest.php / PierBottlesTest.php / CollectBottleTest.php
│   │   └── StoreBottleTest.php / OpenBottleTest.php / ReactionTest.php / ItemsTest.php
│   └── Unit/OperationTokenServiceTest.php     発行・再利用・消費・セッション紐付け
├── public/index.php                           Nginxの公開ルートはpublic/
├── composer.json / composer.lock              PHP 8.2環境で解決したLaravel 12・Socialite
└── .env.example                               第3節のプレースホルダ
```

**ルート登録は1か所。** `bootstrap/app.php` で通常の `web.php` を登録。そこから `Route::prefix('api')->middleware('auth:web')->group(base_path('routes/api.php'))` として一度だけ読み込む。`api.php` 内のパスは `home/sync` のように書く。これでA03〜A10にも `web` ミドルウェアのセッション開始とCSRF検証が適用される。CORSのプリフライトはグローバルの `HandleCors` が認証前に処理する。設計上の変更点は、当初のツリーにあったSanctumのstateful API登録をこの構成へ置き換えたこと。[LaravelのCSRF検証](https://github.com/laravel/docs/blob/12.x/csrf.md#x-csrf-token)

## 3. 別ドメインの認証とデモ機の設定

| 設定 | .env.example に載せる値 | 用途 |
| --- | --- | --- |
| APP_URL | https://api-demo.invalid | APIの公開URL |
| FRONTEND_ORIGIN | https://frontend-demo.invalid | 許可オリジン。スキームと必要なポートを含み、パス・末尾スラッシュは付けない。ログイン完了時はこのオリジンの / に戻す |
| GOOGLE_REDIRECT_URI | https://api-demo.invalid/auth/google/callback | Google側にも同じ公開URLを登録 |
| GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET | 空欄 | 実値はデモ環境の.envへ |
| DB_CONNECTION / SESSION_DRIVER / CACHE_STORE | mysql / database / file | デモは単一のAPIホスト。PHP-FPMの全ワーカーが同一の書き込み可能なファイルキャッシュを使用 |
| SESSION_DOMAIN | null | CookieのDomain属性を省略しAPIホスト専用にする |
| SESSION_SECURE_COOKIE / SESSION_HTTP_ONLY / SESSION_SAME_SITE / SESSION_LIFETIME | true / true / none / 10080分（7日） | HTTPS上でクロスサイト送信するセッションCookie。無操作でも7日間維持 |

1. A01はトップレベルの画面遷移。SocialiteでOAuthのstateをセッションに保持し、A02で検証する。`google_sub` で利用者を識別し、初回はユーザーと空の4枠を同一トランザクションで作成する。同一subの同時登録は一意制約で1人に収束させる。ログイン後にセッションIDを再生成し、固定のフロントURLへ302で戻す。
2. SPAの起動・再読込時はA03でログイン状態を確認する。フロントはAPI向けfetchに `credentials: 'include'` と `Accept: application/json` を指定する。A03が返した生のCSRFトークンをメモリに保持し、POSTには `Content-Type: application/json` と `X-CSRF-TOKEN` を付ける。セッションIDはHttpOnly Cookieに保持する。
3. `config/cors.php` では `paths=['api/*']`、`allowed_origins=[FRONTEND_ORIGINの値]`、`supports_credentials=true`。GET・POST・OPTIONS、Accept・Content-Type・X-CSRF-TOKENを許可。許可OriginへのAPI応答・エラー応答・プリフライトで正しいCORSヘッダーを返す。A01・A02は画面遷移のためCORS対象外。
4. デモの実ドメインが決まったら上表のURLとSPA側のAPIベースURLを置換する。サーバー用の.envをSFTPで転送し、設定キャッシュは生成しない。両サイトをHTTPSで開き、デモ用ブラウザではこのサイトの組み合わせでAPI側のログインCookieを送信できることを確認する。サードパーティCookieの遮断・分離はCORS許可だけでは解除できない。[MDNのCookie付きCORS](https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/CORS#third-party_cookies)

## 4. 画面別の操作とAPI契約

### 4.1 画面から引く

| 画面 | 操作順と表示に使うデータ |
| --- | --- |
| ログイン・全画面共通 | 起動時のA03が403ならログイン画面へ。Googleボタン→A01→A02→フロントのホーム→A03。200でCSRFを取得した後に画面用APIを呼ぶ。 |
| ホーム | 初回・再読込・フロント側のAPIポーリング周期にA04。ホームへの到着は30分ごとにバックエンドが管理し、返った4枠を位置どおりに描く。回収対象を別に表示。受信ボトルはA06で開封し、取得済み本文を表示。新規入手アイテムのみA10の一覧へ反映し、A07で海に流す。自分の回収対象は同期時の反応を表示し、確認時だけA09を呼ぶ。 |
| 桟橋 | 入場・再訪時にA05。最大4本をカテゴリー色で表示。本文プレビューと「ランダムに釣る」の対象選択は表示中の一覧からフロントで行う。選んだ1本にA06、その後のデコ選択・海に流す操作はホームと同じA10・A07。 |
| 作業台 | A10で使えるリボンを表示。本文の編集、カテゴリー・リボンの選択後、確定時のA08で1本作る。設定の回収時間をこのとき送る。 |
| 木箱 | A10のdecorationsとribbonsを表示。デフォルト品と抽選取得品は繰り返し使える。 |
| 設定モーダル | 興味カテゴリーと回収までの時間はフロントのlocalStorageに保存。A04にはカテゴリー配列、A08には時間数を渡す。変更前の受信枠や投稿済みの回収時刻はそのまま。 |

### 4.2 APIから引く

A03〜A10の成功応答はラッパーのないJSONオブジェクト。日時は日本時間のRFC 3339文字列（例 `2026-12-08T12:00:00+09:00`）。アイテムIDはJSON整数、UUID・トークンは文字列。利用者IDは認証済みセッションから得る。POSTの業務入力はJSONボディとする。

| ID | メソッド・パス → Controllerメソッド | 入力 → 成功応答 |
| --- | --- | --- |
| A01 | GET /auth/google/redirect → GoogleLoginController.redirect | 引数なし → 302 Google認証画面 |
| A02 | GET /auth/google/callback → GoogleLoginController.callback | Googleのcode・state → 302 SPAホーム。認証拒否・state不一致は403 |
| A03 | GET /api/csrf-token → CsrfTokenController.__invoke | Cookie → 200 {csrf_token} |
| A04 | POST /api/home/sync → HomeController.sync | {categories?: string[] | null} → 200 {slots, returnable_bottles, server_time, next_arrival_at} |
| A05 | POST /api/pier/bottles → PierController.index | {} → 200 {bottles: OfferedBottle[]} |
| A06 | POST /api/bottles/open → BottleController.open | {open_token} → 200 {acquired_item: Item または null, reaction_token} |
| A07 | POST /api/bottles/reactions → BottleController.react | {reaction_token, decoration_id: 整数またはnull} → 200 {"success":true} |
| A08 | POST /api/bottles → BottleController.store | {content, category, ribbon_id: 整数またはnull, return_duration: 整数時間} → 201 {uuid, return_time} |
| A09 | POST /api/home/bottles/collect → HomeController.collect | {collect_token} → 200 {"success":true} |
| A10 | GET /api/items → ItemController.index | 引数なし → 200 {decorations: Item[], ribbons: Item[]} |

**共通オブジェクト**

- Bottle は `{uuid, content, category, ribbon_id, return_time}`。ribbon_idの未選択はnull。
- OfferedBottle は `{bottle: Bottle, open_token}`。A04のslotsはスロット1〜4順の長さ4の配列。各要素はOfferedBottleまたはnull。配列の添字0はDBのslot1。A05のbottlesは0〜4件のOfferedBottle。
- A04のreturnable_bottlesは `{bottle: Bottle, reactions: [{decoration_id}], collect_token}` の配列。装飾を付けた反応を1レコードにつき1件返す。同じ装飾を付けた別ユーザーの反応も数えられる。
- Item は `{id, name, type, is_default}`。typeは `decoration` または `ribbon`、is_defaultは真偽値。A10の種別ごとの配列はID昇順。取得結果が空なら空配列を返す。

**A04の応答例（新規受信が1本、回収対象が0本）**

```json
{
  "slots": [
    {
      "bottle": {
        "uuid": "add1379d-a5f7-4078-bbc5-151d25ec8c10",
        "content": "今日はひと息つけた。",
        "category": "work-school",
        "ribbon_id": null,
        "return_time": "2026-12-09T00:00:00+09:00"
      },
      "open_token": "<発行済みトークン>"
    },
    null, null, null
  ],
  "returnable_bottles": [],
  "server_time": "2026-12-08T12:00:00+09:00",
  "next_arrival_at": "2026-12-08T12:30:00+09:00"
}
```

**入力と失敗時の契約。** categories省略またはNULLはlocalStorageに設定がなく全カテゴリーを候補にする。空配列は0件、配列は指定カテゴリーだけを候補にする。要素は第7節の値で重複不可。本文は空白のみを拒否し、最大140文字、時間は整数の範囲を検証。ribbon_id・decoration_idはキーを送り、選択なしはnull。入力不足・型・範囲の誤りは422（Laravel形式のmessage・errors）。認証失敗・操作権限・アイテム使用不可は403（message）。CSRF検証失敗は419（message）。POSTでセッションもCSRFも無効なら先に動くCSRF検証の419を許容する。419時はA03で再初期化し、未認証ならログインへ戻る。保存・応答失敗時の再試行・復旧処理は現時点では実装対象に含めない。A03〜A10の利用者別応答にはエラーを含め `Cache-Control: no-store` を付ける。

## 5. DBの作成順と利用方法

MySQL 8.0.46/InnoDB、業務日時は日本時間（Asia/Tokyo、UTC+09:00）。DATETIMEには日本時間を秒単位で保存し、LaravelとログのタイムゾーンもAsia/Tokyoとする。DB定義と初期アイテムは `database/schema.sql` を唯一の適用元とする。phpMyAdminで作成済みの対象DBを選んでインポートし、ローカルのテストDBにも同じSQLを取り込む。LaravelのマイグレーションとSeederはこの構成で使用しない。アプリが使うテーブルは7個で、migrationsテーブルも作らない。詳細型・NULL制約は設計書第2章を適用する。

`schema.sql` は対象7テーブルを子から順にDROP TABLE IF EXISTSで削除し、下表の順でCREATE TABLEを書き、最後に第7節の固定IDのitemsへINSERTする。CREATE DATABASE・USE・CREATE USER・GRANTは含めず、本番用の書換え・記述削除は不要。再実行は全データ初期化となり、既存データを維持する更新ではない。適用前にバックアップとアクセス停止を行う。詳細は[デプロイ時の追加作業項目](./デプロイ時の追加作業項目.md)を参照する。

| 作成順・テーブル | 主キー・列・制約 | 使う場所 |
| --- | --- | --- |
| 1 users | id、google_sub（一意、大文字小文字を区別）、created_at、last_sync_time | A02・A04。作成時刻で初期化 |
| 2 sessions | 標準DBセッション列。nullableのuser_idに索引とusersへのFK、削除時CASCADE | A01〜A10 |
| 3 items | id、name、type、is_default | A06〜A08・A10 |
| 4 bottles | uuid（CHAR(36)主キー）、user_id→users CASCADE、content、category、ribbon_id→items SET NULL、return_time | A04〜A09。索引は(category,return_time)、return_time、(user_id,return_time)、ribbon_id |
| 5 home_states | user_id主キー→users CASCADE、slot1〜slot4はnullableでbottles.uuidへSET NULL | A02・A04・A06・A09 |
| 6 user_items | (user_id,item_id)複合主キー。users・itemsへのFKはCASCADE | A06の当選で挿入、A07・A08・A10で所持判定 |
| 7 reactions | (bottle_uuid,user_id)複合主キー。bottles・usersへのFKはCASCADE、decoration_id→itemsはnullableでSET NULL | A07で登録、A04で回収対象の表示、A09で連動削除 |

Bottleは非連番文字列主キーuuid、HomeStateは非連番主キーuser_idを明示。文字セット・照合順序はDB設計書2.9節を採用する。日時列はusers.created_at、users.last_sync_time、bottles.return_time、sessions標準列に限定する。user_itemsとreactionsの更新には複合キーの全列を条件にしたQuery Builderを使用する。

## 6. 操作トークンと更新境界

OperationTokenServiceは、現在のリクエストのセッションを使用し、各機能に次の3操作を提供する。実装するメソッド名と引数順を固定する。

| 呼び出し | 契約 |
| --- | --- |
| issue(operation, uuid, source = null, slot = null) → string | operationはopen・reaction・collect。open時はsourceがhomeまたはpier、homeのみslotが1〜4。collectはhome。現セッションで同じ組の未使用トークンが24時間以内なら再利用し、期限を延長しない |
| resolve(operation, token) → 配列 | uuid、source、slot、issued_atを返す。操作・現在のセッション・未使用状態・発行から24時間以内かを検証。期限切れ・セッション外・使用済み・未知の値は403。対象UUIDはこの結果から得る |
| consume(operation, token) → void | 対応操作の成功後にセッションから除去する |

A01〜A10のうちセッション内の権限を書き換えるルートにSession Blockingの `block()` を適用する。同一セッションCookieの並行要求を直列化し、要求終了時に解除する。Laravel既定の最大保持時間と待機時間はいずれも10秒だが、要求が完了すればそれより早く解除する。最大保持時間は異常終了時のロック期限、待機時間は先行要求の終了を待つ上限となる。A04・A06はさらにDBトランザクション内で対象のhome_states、usersまたはbottles行を `lockForUpdate()` する。これは同じDB行への競合更新を防ぐMySQLの行ロックで、commit/rollback時に解除する。セッションロックとは別物。別セッションから同一ユーザーを操作する場合はDB行ロックで直列化する。

- **A04 同期。** フロントのAPIポーリング頻度とは独立して、ホーム到着間隔30分をバックエンドで判定する。トランザクション内でusers行とhome_states行をロックしてlast_sync_timeと最新スロットを読む。UTC Unix秒で `floor(now/1800) - floor(last_sync_time/1800)` を計算し、空き枠数との小さい方を新規受信上限とする。`return_time > now`、`user_id != 認証済みユーザー`、現在の枠に未登録、カテゴリー条件一致（categories省略・NULLなら条件なし）の投稿から抽出して空き枠の番号順に格納する。本人のreactions行がある投稿はdecoration_idの値にかかわらず新規抽出から除外する。他者の反応だけでは除外しない。候補数や空き枠にかかわらずlast_sync_timeを更新し、次の共通30分境界をnext_arrival_atに返す。本人のreturn_time ≤ nowの投稿は回収確認まで毎回提示する。
- **A05 桟橋。** `return_time > now`かつ`user_id != 認証済みユーザー`の投稿から、カテゴリーでは絞らず、本人の反応がある投稿を除外し、重複なしでランダムに最大4件。再訪時も既発行の有効な権限を維持。
- **A06 開封。** 権限を検証し、ホーム由来なら提示時のslot番号とUUIDが今も一致する場合だけ枠を解放。アイテム抽選を20%の確率で1回実行し、当選時は全デフォルト品を除いたマスターから1件抽選する。既所持アイテムも抽選候補に含める。新規入手の場合のみuser_itemsに挿入し、そのアイテムをacquired_itemで返す。既所持品当選・落選・候補なしはいずれもacquired_item=null。DB確定後にopenを消費しreactionを発行・再利用。有効な提示後に投稿が物理削除された場合も抽選可能。
- **A07 海に流す。** reactionとデコの権限を先に検証。トランザクションで対象ボトルをロックし、存在すれば反応を登録。選択なしでもNULLの行を作る。別の有効トークンで既に同じ組が登録済みなら先の値を維持。回収済みで投稿がなくても200。成功時にreactionを消費し、それ以外のDBエラーは伝播させる。
- **A08 投稿。** リボン指定時は種別と「デフォルトまたは所持」を検証。サーバでUUIDとreturn_time（現在時刻＋指定時間）を確定し、ログイン中のユーザーの投稿として登録する。
- **A09 回収。** collectからUUIDを復元し、トランザクション内で投稿をロック。本人の投稿かつreturn_time ≤ nowなら物理削除して確定後にトークンを消費。別セッションが既に回収した場合や消費済みの再送は403とし、画面はA04で再同期する。
- **A10 木箱。** デフォルトと本人の所持品の和集合を種別ごとに返す。A06で獲得した品は直後のA07・A08でも使用できる。

DB保存後のセッション保存失敗や応答消失に対する再試行・復旧処理は今回実装しない。

## 7. フロントとの値の取り決め

| 項目 | デモで使う値 | 根拠・設定先 |
| --- | --- | --- |
| カテゴリー | romance＝恋愛、relationships＝人間関係、work-school＝仕事／学校、other＝その他 | localStorageにカテゴリー設定があれば選択値をAPIへ送る。未設定なら`categories`を省略し、全カテゴリーを候補にする |
| 回収時間 | 12〜72時間の整数、1時間刻み、初期24時間 | 既存のReturnTimeSettings.jsx・Home.jsxに合わせる |
| ホームの枠・桟橋の表示 | 固定4枠・最大4件 | 設計書第1章 |
| ホーム到着時刻 | 全員共通で日本時間の毎時00分・30分 | `config/bottles.php`。到着時刻を跨いだ後のA04で割り当てる。A04の呼び出し頻度はフロント側 |
| 本文長・当選率 | 最大140文字・20% | バックエンド仕様値。文字数はUnicodeコードポイント数で検証 |
| 抽選候補 | 全デフォルト品を除くマスター全品。既所持品も含む | 既所持品当選時はDBに重複登録せず、acquired_item=null |
| セッションCookie | 無操作7日で期限切れ | `SESSION_LIFETIME=10080` 分。明示的ログアウトは別機能として設けない |
| 操作トークン | A06のopen_token、A07のreaction_token、A09のcollect_token。各64文字の安全な乱数 | 未使用時は発行から24時間で失効。再提示で期限延長しない。操作後に消費。CSRFトークンとOAuth stateとは別物 |
| 同時リクエスト制御 | Session Blockingは要求終了時に解除 | ルートの`block()`既定値を使用。最大保持10秒、待機10秒。MySQL行ロックはトランザクション終了時に解除 |
| DB行ロック | 同期・開封・投稿・回収などのトランザクション内で対象ユーザー行またはボトル行を`lockForUpdate()`する | MySQLが行ロックを保持し、同じ行の同時更新を防ぐ。LaravelのSession Blockingとは別のロック |

**アイテムID。** DBとAPIは整数、フロントのSVGは文字列キーを使用する。デモマスター23件は下記の対応に固定し、schema.sqlの末尾で固定IDのitemsを挿入する。再実行するとテーブルごと初期化される。デフォルトはデコ1件と赤・青のリボン2件で、残りの20件は抽選対象とする。

| 種別 | DBのID → フロントの描画キー | 全員が最初から使えるID |
| --- | --- | --- |
| decoration | 1 heart、2 hug、3 heart-hands、4 handshake、5 pray、6 exploding-head、7 pleading-face、8 melting-face、9 cry、10 sob、11 pensive、12 eyes、13 scream | 1。nameはfrontend/src/data/reactions.jsの同じキーのname |
| ribbon | 101 red、102 blue、103 green、104 yellow、105 white、106 black、107 pink、108 purple、109 orange、110 lightblue | 101・102。nameは下表 |

リボンの描画キーは `frontend/src/components/svg/ribbons/ribbonColors.js` と一致させる。同ファイルには表示名がないため、既存の赤・青の表示名を引き継ぎ、全10色のnameを次のように固定する。

| ID | 描画キー | name | is_default |
| --- | --- | --- | --- |
| 101 | red | 赤いリボン | 1 |
| 102 | blue | 青いリボン | 1 |
| 103 | green | 緑のリボン | 0 |
| 104 | yellow | 黄色いリボン | 0 |
| 105 | white | 白いリボン | 0 |
| 106 | black | 黒いリボン | 0 |
| 107 | pink | ピンクのリボン | 0 |
| 108 | purple | 紫のリボン | 0 |
| 109 | orange | オレンジのリボン | 0 |
| 110 | lightblue | 水色のリボン | 0 |

プレビューの文字数、カテゴリー色、一覧内ランダム選択、演出はフロントの責務。バックエンドはA04・A05で本文全体を返す。

## 8. 結合時の完了条件

| 操作 | 合格条件 |
| --- | --- |
| 同じschema.sqlをローカルの空のMySQLとphpMyAdminからデモDBに取り込み、同じGoogleアカウントで2回ログイン | デモDBの利用者・ホーム状態各1件。4枠は初回NULL。state不一致は403。OAuth後にセッションIDが変わる |
| 実際に別ドメインへ配備しデモブラウザでA01→A02→A03→A04 | A03が200でトークンを返し、Cookie付きA04が200。許可外OriginからA03の本文を読めず、許可外のJSON POSTのプリフライトも通らない。有効セッション＋CSRF欠落は419 |
| ホーム到着30分境界の直前・境界・複数周期経過、満杯、候補不足で同期 | A04は経過境界数と空き枠数の小さい方まで受信し、last_sync_timeを更新してnext_arrival_atを返す。フロントのAPIポーリング頻度はバックエンドで制御しない |
| 自分と他者の流通中ボトルを用意してホーム同期・桟橋取得 | 自分の投稿はどちらにも表示されず、他者の対象投稿だけが候補になる |
| 2人分のデータで投稿→桟橋・ホームで提示→開封→デコ付きで流す→期限到来→投稿者が回収 | 201のUUIDが各画面で一致し、当選品は直後に使用可能。A04で装飾を確認後、A09で投稿削除・他者の枠NULL・反応削除。反応済みの投稿はデコの有無にかかわらず本人のホーム・桟橋の新規抽出から除外し、デコなしの反応は投稿者への装飾表示に含めない |
| 既所持アイテムが当選、未所持アイテムが当選、落選、候補なし | 既所持品は重複レコードを作らずacquired_item=null。新規入手だけレコードを作り、アイテム情報を返す。落選・候補なしもnull |
| 未所持品・種別違い、無効カテゴリー、12時間未満を入力 | 使用不可は403、入力不正は422 |
| 同一トークンを2タブから送る。同一ユーザーの別セッションで同期・開封。提示後に別ユーザーが投稿を回収 | 同一トークンは一度だけ消費。別セッションの有効トークンで同じ投稿を再抽選することは許容。提示後削除でも有効なopen・reactionは正常処理。別の有効reactionによる重複登録は既存1件のまま200 |
| セッション有効期間を確認 | 7日間無操作で維持し、期限切れ後は再ログインが必要。CSRF値・操作トークンはセッションに紐づく |
| 未使用操作トークンの寿命 | 発行から24時間後は403。再提示で発行時刻を延長しない |

APIのFeatureテストはMySQLで外部キーと複合主キーを検証する。通常のLaravelテストではCSRF検証が省略されるため、CORS、419、Googleから戻った直後のCookie送信はデモ機のブラウザでも確認する。[LaravelのCSRFテスト時の動作](https://github.com/laravel/docs/blob/12.x/csrf.md#csrf-excluding-uris)

### 共通工程で固定したAPI契約

2026年12月8日のG01で、第4節のA01〜A10のURI・メソッド・Controller・入力・成功JSON・エラー形式を共通契約として確認した。新規抽出の除外は第6節の本人の反応の有無に従い、提示済みの有効な操作トークンや既存ホーム枠を取り消す処理は追加しない。
