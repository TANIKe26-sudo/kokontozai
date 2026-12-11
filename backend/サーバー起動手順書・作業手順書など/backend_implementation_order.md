# バックエンド実装順序と作業分割の考え方

共通基盤は [共通基盤作成手順書](./共通基盤作成手順書.md) のG01〜G09を先行して完成させる。共通工程の範囲・順序・完了判定は同手順書を優先する。本資料の業務機能や配備の工程は、その後の参考とし、G01〜G09の実施条件に含めない。

対象の実装仕様書は [backend_implementation_spec.md](./backend_implementation_spec.md)、業務ルールの原典は [bottle_app_api_db_design.md](./bottle_app_api_db_design.md)。パスは `もやっ島/backend` を起点に記す。

## 1. 完了済みの基盤

次の作業はbackendに反映済み。再実施せず、この状態から機能実装を始める。

| 完了項目 | 現在の内容 |
| --- | --- |
| Laravel実行基盤 | Laravel 12、PHP 8.2向けComposer設定とcomposer.lock、Socialite、vendor、artisan |
| ローカル環境 | .env.example、ローカル.env、APP_KEY、Docker内のPHP 8.2.36で実行 |
| セッションと通信の土台 | CORS設定、Googleサービス設定、SameSite=None・Secure Cookie、ローカルhealthルート |
| 起動・確認 | php artisan serve、/api/health、/up。起動手順書に初回セットアップを記載 |
| 基盤テスト | health GET/POST、暗号化往復、credential付きCORS preflightの4件が成功 |

APP_KEYはローカル.envに保持し、GitHubに共有しない。セッションは共通SQLのsessionsテーブルを使うdatabase、キャッシュはfileとする。新規環境ではSQL適用までセッションをfileにし、適用後にdatabaseへ切り替える。共通工程の実施結果は共通基盤作成手順書に記録する。

## 2. これからの実装順

番号が先の項目ほど先行する。同じ項目内の明記した並行作業は、共通契約を先に固定すれば独立して進められる。

| 順 | 対象 | 作成・変更するもの | 完了条件 |
| --- | --- | --- | --- |
| 1. APIとDB契約の確定 | SQL・APIの共通部分 | specの確定値をschema定義へ落とす。各レスポンス形、HTTPエラー、カテゴリー、アイテムID、token serviceの呼出契約をレビュー可能な形に固定 | 各機能が同じ列・JSON・トークン仕様で実装でき、担当間の判断待ちがない |
| 2. DB共通定義 | `database/schema.sql` | 7テーブル、型・キー・FK・index、items初期23件 | 空DBへの適用・既存テーブルの再作成、件数と全FKを確認。phpMyAdminへ渡すものと同一ファイル |
| 3. モデルと共通部品 | `app/Models/`、`app/Services/OperationTokenService.php`、各Form Request、`app/Policies/`、`app/Http/Resources/` | SQLに対応するモデル、セッション権限、入力検証、認可、JSON整形 | 各部品を実DBのテストレコード・Laravelテストセッションで単独検証 |
| 4. 独立した業務Service | `app/Services/` | 投稿、アイテム一覧、開封、リアクション、ホーム同期、桟橋取得、回収 | ServiceごとのテストでDB状態・応答用データ・失敗時の挙動が確定 |
| 5. HTTP接続 | Controllers、`routes/web.php`、`routes/api.php`、middleware | A01〜A10、認証、CSRF、CORS、no-store、session blocking | 各APIのHTTP Featureテストが成功 |
| 6. フロー結合 | Featureテスト | 投稿→提示→開封→反応→回収、複数タブ、別セッション | 一連のDB状態遷移とトークン消費を確認 |
| 7. デモ配備 | schema.sqlをphpMyAdmin、ファイルをSFTP | 空のDBへSQLをインポート。PHP 8.2向けvendor・アプリ・環境別.envを配備 | 実ブラウザで完全別ドメインのログインCookie、CORS、CSRF、各画面を確認 |

順1〜3の共通土台が完了する前に、全員が同じModelやschema.sqlを別々に編集する並行作業は避ける。順4から機能別Serviceを並行化し、順5でルートと認証をまとめて結合する。

## 3. 次に着手する作業の中身

### 3.1 共有契約を固定する

実装仕様書の値をそのまま使う。まだ決め方が曖昧な項目や原典と食い違う項目は、実装を始める前にこの資料へ決定を書く。

- schema.sqlの7テーブルの列型、照合順序、FK削除動作、index、items固定ID
- Bottle、Item、slots、returnable_bottlesのJSON形
- A01〜A10のURI、body、成功・失敗status
- 操作トークンserviceのissue・resolve・consumeの引数と返却値
- 開封用トークンは同一セッションで一度消費される。桟橋で再抽出された場合に新しいトークンを発行できる点も含め、原典のトークン状態遷移どおりに実装する（自己投稿はホーム・桟橋の双方で候補から除外する）

作業仕様にない新しい機能やDB列をこの段階で追加しない。仕様にある未確定値の決定は、仕様書の決定欄を更新して全員の参照元を一つにする。

### 3.2 schema.sqlを作る

`database/schema.sql` に、対象7テーブルを子から順にDROP TABLE IF EXISTSで削除する処理を記述し、その後users、sessions、items、bottles、home_states、user_items、reactionsをFK依存順に作成する。末尾でアイテムを固定IDで投入する。空のテストDBでSQLを全適用し、以下を確認する。

- SHOW TABLESでアプリ用7テーブル
- SHOW CREATE TABLEで各PK・複合PK・FK・ON DELETE動作
- itemsがdecoration 13件、ribbon 10件でID・名前・typeが仕様どおり。デフォルトは1・101・102
- UUID列と参照列の型、長さ、charset、collationが一致

SQL更新後は、初期化を許可したテストDBへ同じファイルを再適用して確認する。既存テーブルの全データが消えるため、稼働中デモDBへ適用するときはバックアップとアクセス停止を行う。既存データを維持する更新には別途ALTER差分を用意する。詳細は[デプロイ時の追加作業項目](./デプロイ時の追加作業項目.md)を参照する。

### 3.3 モデルと単独テストを作る

| ファイル | 主な確認 |
| --- | --- |
| `app/Models/User.php` | 認証主体、bottles・homeState・itemsの関連 |
| `app/Models/HomeState.php` | user_id主キー、4スロットの読み書き |
| `app/Models/Bottle.php` | uuid主キー、投稿者・リボン・リアクション関連、期限抽出 |
| `app/Models/Item.php` | 種別、デフォルト属性、所持者との関連 |
| `app/Services/OperationTokenService.php` | 同じ権限の再利用、期限、消費、sourceとslotの照合 |
| 5つのForm Request | 入力必須・型・範囲。アイテム権限と対象所有権はPolicyに残す |
| 2つのPolicy | 投稿者とreturn_time、item typeとdefault/ownership |
| 2つのResource | 仕様のJSONキー、nullable、日本時間（+09:00）の日時、Item共通形式 |

業務ServiceはHTTP Controllerを経由せずテストできるようにする。テストデータは共通SQLで作ったテストDBへテスト内で挿入し、処理ごとにトランザクションで戻す。

### 3.4 業務機能をService単位で作る

| Service | 依存 | 単独テスト |
| --- | --- | --- |
| Bottle投稿 | User、Bottle、ItemPolicy、設定 | 本文・category・return_duration・ribbon_idを検証し、uuidとreturn_timeを作成 |
| Item一覧 | User、Item、user_items | defaultと本人所持品の和集合を種別別に返す |
| Bottle開封 | User、HomeState、Item、token service | slot照合、抽選、候補なし、所持登録、token遷移 |
| Reaction | User、Bottle、ItemPolicy、token service | decorated/null、重複、削除済み投稿を処理 |
| Home sync | User、HomeState、Bottle、token service | 30分到着境界、空枠、候補不足、localStorage由来のカテゴリー、user_idによる本人投稿除外、本人のデコなし反応による除外、returnable |
| Pier取得 | User、Bottle、token service | 最大4件、`return_time > 現在時刻`かつ本人投稿除外、本人のデコなし反応がある投稿を除外、トークン再利用 |
| Collection | User、BottlePolicy、token service | 所有者・期限、削除、FK連動 |

開封や投稿などのService試験に必要なDB状態はテスト側で直接準備する。従って、別機能のServiceが完成するまで待つ必要はない。フロー結合のみ、全Serviceの完了後に行う。

## 4. 3人で依存を抑えて分担できるか

**可能だが、完全に依存なしにはできない。** schema、Model、token service、API形式は複数機能が使う共通契約のため、全機能が同時に独自実装すると衝突する。共通土台を先に一度だけ確定し、その後は各機能のServiceと専用テストを分ければ、他の人の作業を待たずにかなりの範囲を検証できる。

実際の担当名は別の分担資料で決める。機能の割当候補は以下。

| 独立作業候補 | 所有する範囲 | 隣の機能との境界 |
| --- | --- | --- |
| 認証・HTTP共通 | Google OAuth、CSRF、CORS、セッション、routes、no-store、HTTP結合試験 | 業務Serviceの公開メソッドとAPI contractを先に合意 |
| 投稿・所持・開封・反応 | Bottle store、items、opening、reaction、item policy、専用試験 | Home/Pierから渡されるtoken payloadと表示用Resourceを共有契約化 |
| 同期・桟橋・回収 | Home sync、pier offers、collection、BottlePolicy、専用試験 | token serviceとBottle/HomeStateモデルの完成版を共有 |

この候補分けで「ServiceとControllerを担当者内で単独テスト」できる。ただし認証担当はDB schema・User Model・セッション方式に依存し、Home/Pier担当はDB・token serviceに依存する。投稿・開封担当もDB・Item Model・token serviceを必要とするため、共通土台なしの完全独立はできない。

### 作業の受け渡しを小さくするルール

1. 順1〜3の共通契約、schema、Models、token serviceを先に共同レビューして固定する。
2. ControllerはServiceの入出力契約だけを呼び、他担当のService内部実装を直接参照しない。
3. 各Serviceに同じテスト用factory/helperと、専用Featureテストファイルを使う。既存MySQLは共用せず、各自のローカルDBでschema.sqlを適用する。
4. 同一ファイルの同時編集を避ける。担当範囲はService・Controller・専用テスト単位で分け、routes・bootstrap・schemaは統合担当が管理する。
5. 共有契約を変えた場合はschema.sqlとAPI仕様を先に更新し、関係するテストを同じ変更で更新する。
6. 各機能のHTTPテストはLaravelの認証済みユーザーを直接用意できるようにし、Googleの実OAuthは最後の結合確認に限定する。

一人で独立して完結できるのは共通土台のうち明確に切れる部品に限られる。現実的な目標は「共通土台では合意が必要、業務機能では各担当が自分のService・Controller・テストを一続きに完成できる」状態。

## 5. 作業後の結合確認

- 基盤4テストを維持し、各機能のFeatureテストを追加して `php artisan test` を通す
- composer.lockを共有し、各開発者は `composer install` を実行
- ローカルはDocker内のPHP 8.2.36、依存解決はPHP 8.2 target
- ルートを追加したら `php artisan route:list` で重複・prefix・middlewareを確認
- デモサーバーはコマンドラインを使わず、schema.sqlをphpMyAdmin、ファイルをSFTPで配備する
- 別ドメインのCookie送信はCORS設定だけではブラウザ制限を越えないため、実デモブラウザでGoogleログインから確認する

