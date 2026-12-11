# バックエンドのファイル別依存関係

共通基盤は [共通基盤作成手順書](./共通基盤作成手順書.md) のG01〜G09を先行して完成させる。共通工程の範囲・順序・完了判定は同手順書を優先する。本資料の業務機能や配備の工程は、その後の参考とし、G01〜G09の実施条件に含めない。

分担を決める前に、[実装仕様書](./backend_implementation_spec.md)の作成・変更対象を、自作ファイルへの依存で分ける。パスは `もやっ島/backend/` を起点とする。担当者はここでは割り当てない。

## 判定の前提

- DBと `database/schema.sql`、環境変数、`config/` の共通設定、Composerの依存ライブラリ、Laravel標準機能は使用可能とする。DB上のデータも検証用に用意できるものとする。
- 「単体」は、対象の処理を実行するときに**他の自作PHPファイルの実装が不要**という意味。Laravel、DB、セッションなどを使うことはある。ファイルを直接URLで開ける、またはPHP単体で実行できるという意味ではない。
- 呼び出し元がまだ完成していなくても、対象をLaravel上で直接呼ぶ検証コードや仮の呼び出し元を用意できる。仮の呼び出し元は製品用ファイルの完成条件には含めない。
- Modelの関連メソッドは、関連先Modelのファイルに依存する。関連メソッドを呼ばず列だけ扱う場合と、ファイル全体を完成・検証する場合を区別する。
- 以下は仕様書に基づく設計上の依存。実装方法で変わる箇所は明示し、DBへの直接アクセスで意図的に依存を外すことは前提にしない。

## 1. 他の自作PHPファイルなしで処理を作れるもの

| ファイル | 主な呼び出し元 | 単体で扱う内容・利用する共通基盤 |
| --- | --- | --- |
| `app/Http/Requests/SyncHomeRequest.php` | `HomeController::sync` | categoriesの型・値。Laravelの入力検証と設定値 |
| `app/Http/Requests/CollectBottleRequest.php` | `HomeController::collect` | collect_tokenの入力形式 |
| `app/Http/Requests/StoreBottleRequest.php` | `BottleController::store` | 本文、カテゴリー、リボンID、時間の入力形式。所持・使用権限はPolicy側 |
| `app/Http/Requests/OpenBottleRequest.php` | `BottleController::open` | open_tokenの入力形式 |
| `app/Http/Requests/ReactToBottleRequest.php` | `BottleController::react` | reaction_tokenとdecoration_idの入力形式。使用権限はPolicy側 |
| `app/Http/Resources/BottleResource.php` | ホーム・桟橋の応答生成 | 渡されたボトルデータを仕様のJSON形式に整形。データ取得は呼び出し側 |
| `app/Http/Resources/ItemResource.php` | 開封・アイテム一覧の応答生成 | 渡されたアイテムデータを仕様のJSON形式に整形。データ取得は呼び出し側 |
| `app/Http/Middleware/NoStore.php` | APIルートのミドルウェア | Laravelの応答にCache-Controlを付与 |
| `app/Http/Controllers/Api/CsrfTokenController.php` | APIルート A03 | 現在のLaravelセッションからCSRFトークンを返す |
| `app/Services/OperationTokenService.php` | ホーム・桟橋・開封・反応・回収の各処理 | Laravelセッション上でトークンの発行、検証、消費。有効期限は設定を使用 |

Resourceは、入力を渡される値として整形する構成を前提とする。RequestにDB参照やPolicy呼び出しを追加した場合は、その参照先への依存が生じる。

## 2. 他の自作ファイルの実装に依存するもの

| ファイル | 主な呼び出し元 | 完成・検証に必要な自作ファイル |
| --- | --- | --- |
| `app/Models/User.php` | 認証、Controller、各Service | 関連メソッドは `Bottle.php`、`HomeState.php`、`Item.php`。認証主体としての基本動作はLaravelとDBで検証可能 |
| `app/Models/HomeState.php` | ホーム同期・開封 | 関連メソッドで参照する `User.php`、`Bottle.php`。列の読み書き自体はDBのみで検証可能 |
| `app/Models/Bottle.php` | 投稿・ホーム・桟橋・反応・回収 | 関連メソッドで参照する `User.php`、`Item.php`。列の読み書き・期限条件自体はDBのみで検証可能。reactionsは仕様上、Query Builderで扱う |
| `app/Models/Item.php` | アイテム一覧・抽選・Policy | 所持者への関連メソッドは `User.php`。列の読み書き自体はDBのみで検証可能 |
| `app/Policies/BottlePolicy.php` | 回収処理 | `User.php`、`Bottle.php`。投稿者と回収時刻を判定 |
| `app/Policies/ItemPolicy.php` | 投稿・反応 | `User.php`、`Item.php`。種別とデフォルトまたは所持を判定 |
| `app/Services/HomeSyncService.php` | `HomeController::sync` | `User.php`、`HomeState.php`、`Bottle.php`、`OperationTokenService.php`。回収対象やトークンも扱う |
| `app/Services/PierBottleService.php` | `PierController::index` | `User.php`、`Bottle.php`、`OperationTokenService.php` |
| `app/Services/BottleCollectionService.php` | `HomeController::collect` | `User.php`、`Bottle.php`、`BottlePolicy.php`、`OperationTokenService.php` |
| `app/Services/BottleOpeningService.php` | `BottleController::open` | `User.php`、`HomeState.php`、`Item.php`、`OperationTokenService.php`。所持記録はDBで扱う |
| `app/Services/BottleReactionService.php` | `BottleController::react` | `User.php`、`Bottle.php`、`ItemPolicy.php`、`OperationTokenService.php`。反応記録はDBで扱う |
| `app/Http/Controllers/Auth/GoogleLoginController.php` | `routes/web.php` A01・A02 | `User.php`、`HomeState.php`。OAuth連携にはSocialiteとGoogle設定も必要 |
| `app/Http/Controllers/Api/HomeController.php` | `routes/api.php` A04・A09 | `SyncHomeRequest.php`、`CollectBottleRequest.php`、`HomeSyncService.php`、`BottleCollectionService.php`、`BottleResource.php` |
| `app/Http/Controllers/Api/PierController.php` | `routes/api.php` A05 | `PierBottleService.php`、`BottleResource.php` |
| `app/Http/Controllers/Api/BottleController.php` | `routes/api.php` A06〜A08 | `StoreBottleRequest.php`、`OpenBottleRequest.php`、`ReactToBottleRequest.php`、`BottleOpeningService.php`、`BottleReactionService.php`、`ItemResource.php`。投稿処理は下記参照 |
| `app/Http/Controllers/Api/ItemController.php` | `routes/api.php` A10 | `User.php`、`Item.php`、`ItemResource.php`。一覧取得処理は下記参照 |
| `routes/api.php` | `routes/web.php` | A03〜A10の各Controllerと `NoStore.php`。認証・セッション等はLaravelの機能 |
| `routes/web.php` | `bootstrap/app.php` | `GoogleLoginController.php`、`routes/api.php` |
| `bootstrap/app.php` | Laravelの起動処理 | `routes/web.php`。CORS・例外の基盤はLaravelと共通設定を使用 |

### 投稿とアイテム一覧の配置に関する不足

現行ツリーには投稿Serviceとアイテム一覧Serviceのファイル名がない一方、実装順序書では両者をServiceとして扱っている。このままではController側に実装するか、別ファイルにするかが決まらない。分担しやすい構成案として `app/Services/BottleStoreService.php`（`User.php`、`Bottle.php`、`ItemPolicy.php`に依存）と `app/Services/ItemListService.php`（`User.php`、`Item.php`に依存）を置き、それぞれのControllerから呼ぶ。これは既存ツリーの不足に対する提案であり、実装済みファイルではない。

## 3. テストファイルの依存

テストは対象ファイルを呼び出す側であり、そのファイルが動くための依存には含めない。上記の単体部品はLaravelの検証環境とテスト用入力を使い個別に確認できる。対象が他の自作ファイルに依存する場合、完成版に加えて代替実装やモックを使う方法もあるが、実際の結合確認には本物が必要。

| ファイル | 検証対象 |
| --- | --- |
| `tests/Unit/OperationTokenServiceTest.php` | `OperationTokenService.php` とテスト用セッション |
| `tests/Feature/GoogleLoginTest.php`、`CrossSiteSessionTest.php` | 認証Controller、ルート、セッション・CORSなどの接続 |
| `tests/Feature/HomeSyncTest.php`、`PierBottlesTest.php`、`CollectBottleTest.php` | 対応するルート、Controller、Request、Service、Model、共通部品 |
| `tests/Feature/StoreBottleTest.php`、`OpenBottleTest.php`、`ReactionTest.php`、`ItemsTest.php` | 対応するルート、Controller、Request、Serviceまたは業務処理、Model、共通部品 |

## 4. 共通基盤として今回の分類から外すもの

`database/schema.sql`、`.env.example`、`config/auth.php`・`session.php`・`cache.php`・`cors.php`・`services.php`・`bottles.php`、`composer.json`・`composer.lock`、`public/index.php` は冒頭の前提またはLaravel起動基盤に含める。ただし共通SQLや設定ファイルが実際に完成していることを意味しない。`bootstrap/app.php` とルートは他の自作ファイルを接続するため第2群に掲載した。
