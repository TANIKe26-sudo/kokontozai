# 担当A：認証・所持品一覧 作業手順書

作成: 2026年12月10日。担当者: あなた。全体の統合担当を兼ねる。
[分担一覧](./バックエンド分担一覧.md)の着手条件を満たしたらA-01から進む。B・Cの実装完了はA-05まで不要。G01〜G09は作業対象に含めない。

## A-01 外部設定の確認

前提: Dockerと共通テストが正常。参照: [起動手順書](../テスト用サーバー起動手順書.md)、[実装仕様書](../backend_implementation_spec.md)第3節。

作業: ローカルのAPP_URL、FRONTEND_ORIGIN、GOOGLE_REDIRECT_URI、GoogleクライアントID・secretとGoogle側の許可済みリダイレクトURIの一致を確認する。設定値は.envだけに保持し、秘密値を文書やPRへ記載しない。通常のAPP_KEYを作り直さない。

確認: 実ログインに必要な値が揃っているかを記録する。揃わない場合は実ブラウザ確認を保留として明示し、設定不要のA-02・A-03の自動テストを先に進められる。

完了条件: 必要な設定項目と、実ログイン確認の実施可否が明確。

## A-02 所持品一覧

前提: 完成済みUser・Item・ItemResource。Bの抽選・ItemPolicyは使用しない。

作成・変更:
- 新規 app/Services/ItemListService.php
- 変更 app/Http/Controllers/Api/ItemController.php
- 新規 tests/Feature/ItemsTest.php

処理: 認証済みUserについて、items.is_default=trueとuser_itemsの本人所持品の和集合を重複なく取得する。decoration/ribbon別にID昇順でItemResourceへ渡す。GET /api/itemsに200で {decorations:[], ribbons:[]} を返す。所有者IDはリクエスト本文から取得しない。DB更新なし。

検証準備: DatabaseTestCase + CreatesTestData + InteractsWithApiSession。createUser()を2人分作り、grantItem($user, 2)、grantItem($user, 103)、別人への所持登録を用意し、actingAsApiUser($user)後にgetJson('/api/items')。

| 入力・状態 | 期待結果 |
| --- | --- |
| 所持品なし | 既定の1・101・102だけ返る |
| 本人に非既定品・既定品を所持登録 | 和集合で各ID一度だけ。種別別・ID昇順 |
| 他人だけが所持 | 本人の一覧へ混入しない |
| 一方の種別に取得結果なし（試験内のデータ変更で準備） | そのキーは空配列 |
| 未認証 | 403 |
| 正常応答 | Itemのキー・型が一致し、余分なdataラッパーなし、no-store |

確認: docker compose exec app php artisan test --filter=ItemsTest
完了条件: 全ケース成功。入力と期待値をテストコメントへ記載。

## A-03 Google認証の実装と自動テスト

前提: 完成済みUser・HomeState、Socialite、DBセッション。外部応答はテスト内で差し替え可能。

変更: app/Http/Controllers/Auth/GoogleLoginController.php
新規: tests/Feature/GoogleLoginTest.php

処理:
1. redirectでSocialiteのstate付き認証遷移を開始する。statelessでstate検証を省略しない。
2. callbackはcode/stateを検証し、Googleの一意IDをgoogle_subとして取得する。
3. 初回だけUserと空4枠のHomeStateを同一transactionで作る。created_atとlast_sync_timeを現在時刻で初期化。既存ユーザーの枠や時刻をログインのたびにリセットしない。
4. 同じsubの競合は一意制約を使って1人に収束。重複キーだけを対象に既存Userを再取得し、無関係なDBエラーを成功扱いしない。
5. webガードでログインし、セッションIDを再生成する。固定のFRONTEND_ORIGINの / へ302。認証拒否・state不一致は403。

検証準備: DB試験はDatabaseTestCase。Googleユーザー情報と外部通信だけをテストで代替する。認証対象のControllerやUser作成処理を代替しない。state不一致はSocialiteによるstate検証を通す経路を別に確認し、user()を常に成功させる差し替えだけで合格としない。

| 入力・状態 | 期待結果 |
| --- | --- |
| 認証開始 | 302、stateをセッションに保存 |
| 新規google_sub | User・HomeState各1件、全枠NULL、初期時刻が一致 |
| 同一subの再ログイン | 件数は増えず、既存の枠・last_sync_timeを維持 |
| 正常callback | web認証成立、セッションID変更、固定フロントへ302 |
| 拒否・state欠落/不一致 | 403、ユーザー作成・ログインなし |
| ユーザー作成途中のDB失敗 | Userだけを残さずrollback |

確認: docker compose exec app php artisan test --filter=GoogleLoginTest
完了条件: 上記成功。実際の同時登録競合は結合手順I-03でも確認する。

## A-04 実Googleログイン

前提: A-01の設定とA-03が完了。B・Cの業務APIは不要。

操作: ブラウザで /auth/google/redirect → Google → callback → フロントへ遷移。同じブラウザからcredentials付きGET /api/csrf-tokenを呼ぶ。

期待結果: 初回と2回目で同一Userにログインし、A03が200とcsrf_tokenを返す。Cookieが継続する。認証後のホームAPIがまだ501でも、Google認証の失敗とは区別する。

確認結果: URLの組、ブラウザ、実施日、成功/保留をPRへ記録。トークン・Cookie・secretの実値を記録しない。実ブラウザのGoogle認証をモック試験の合格から推定しない。

完了条件: 実GoogleログインとCSRF取得を確認。外部設定待ちなら、この項目は未完了として報告する。

## A-05 個別完了と統合準備

```powershell
docker compose exec app php artisan test --filter='GoogleLoginTest|ItemsTest'
docker compose exec app php artisan test
docker compose exec app php artisan route:list
git diff --check
```

完了条件: 担当3アクションの501解消、A-02〜A-04の結果明記、全テスト成功。Google設定等の秘密値を含まず、他担当ファイルの変更なし。AのPRへ変更・検証・保留項目を記録する。

B・Cの完了前に、[結合手順](./バックエンド結合確認手順書.md)の入力・期待値と実行環境を準備できる。実際のフロー結合と配備用フォルダ生成は全機能マージ後に実施する。

## 2026年12月11日 実装・自動テスト結果

- 作業ブランチ: backend/auth-items。A-02・A-03の実装を追加し、担当3アクションの501を解消した。
- .env.testing.exampleからローカル専用.env.testingを作り、既存のローカルAPP_KEYを設定。試験DB moyattou_testへ初回のschema.sql適用を行った。Googleの実認証情報は使用せず、テスト内のダミー設定とGuzzleのHTTP応答代替を使用した。
- 実装前の共通テスト: 84件・562 assertions成功。認証失敗処理の修正後の全体テスト: 111件・871 assertions成功（担当追加27件）。GoogleLoginTest単独は23件・277 assertions成功。route:listで担当ルートの接続先を確認し、git diff --checkも成功。
- 所持品は既定品・本人所持品の和集合、重複排除、ID順、他人の除外、空配列、未認証403、公開JSON・no-storeを確認した。
- 認証は実Socialiteのstate保存・照合とGoogleユーザー情報のマッピング、初回登録、再ログイン時の状態維持、認証拒否・code/state不正、state再送拒否、DB失敗時のrollbackを確認した。実DBセッションのCookieから認証を復元し、CSRF取得200まで自動テストで確認した。
- Googleの認可コード・トークン拒否（invalid_grant・invalid_token・access_denied、HTTP 400/401/403）は403へ変換する。クライアント設定不備、未知の応答、Google側障害、接続失敗は認証拒否へ変換せず例外として扱う。いずれも未認証の試験でUser・HomeStateが作成されないことを確認した。
- A-04の実Googleログインは未実施。利用者の方針により配備後に行う。[デプロイ時の追加作業項目](../デプロイ時の追加作業項目.md)第5節へ、実認証情報・公開URI・実ブラウザ・Cookie・CSRFの確認を記録した。自動テスト成功から実Googleログイン成功を推定しない。
- 実際の同時登録競合（結合手順I-03）とB・Cを含む業務フロー結合は未実施。全機能統合後に確認する。担当A全体の完了判定には、上記の実ブラウザ確認と後続の結合確認が残る。
