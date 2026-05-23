# 業務アシスタントAI（PHP + MySQL）

メール作成・議事録の要約・文章校正・キャッチコピーなど、定型業務を助ける **AIチャットツール** です。**APIキーをサーバー側にのみ保持**し、ブラウザには一切渡さない構成で、会話履歴は MySQL に保存します。PHP 8 + MySQL によるサーバーサイドの実装です。

> 注意：PHP/MySQL で動くアプリのため、GitHub Pages では動きません。
> ライブデモは PHP が動くレンタルサーバー／共有ホスティングに設置してご覧ください（手順は下記）。

![チャット画面](docs/screenshot-chat.png)

## 主な機能
- ログイン認証（管理者）
- チャットUI（吹き出し・入力中ローディング・自動スクロール）
- **会話履歴の保存**（複数会話を左サイドバーで切り替え・削除）
- クイックアクション：メール作成 / 議事録の要約 / 文章の校正 / キャッチコピー / 箇条書き整形
- **デモモード（APIキー不要）**：サーバー側の簡易ロジックで応答。鍵が無くても必ず動くので、商談のライブでも止まりません
- **LLM連携モード**：サーバー設定にAPIキーを入れると、OpenAI または Anthropic を実際に呼び出して応答

## 技術ポイント（重視した点）
- **APIキーはサーバー側 `config.php` にのみ保持**。ブラウザのHTML・JSには一切出力しない（クライアント露出ゼロを確認済み）
- LLMの呼び出しは **PHPバックエンドが cURL で実行**（ブラウザ→自サーバー→各社API）。失敗時はデモ応答に自動フォールバック
- **会話の文脈**（直近メッセージ）を組み立ててLLMへ送信
- **CSRFトークン**を全フォーム＋AJAX（`X-CSRF-TOKEN` ヘッダ）で検証
- **PDO プリペアドステートメント**で全SQL／正規化スキーマ（conversations → messages・外部キー・ON DELETE CASCADE）
- パスワードは `password_hash`（bcrypt）／セッション固定化対策／出力は全てエスケープ
- `includes/`・`sql/` は `.htaccess` で直接アクセス禁止

## 設定（LLM連携）
`includes/config.php` の `ai` を編集します（このファイルは `.gitignore` 済み）。
```php
'ai' => [
    'provider' => 'openai',   // 'openai' or 'anthropic'
    'api_key'  => 'sk-...',    // 空ならデモモード
    'model'    => '',          // 空なら既定モデル
],
```
`api_key` が空のあいだは **デモモード**で動作します。

## 技術スタック
- PHP 8（フレームワーク不使用）／ MySQL 8（InnoDB・外部キー）／ cURL
- 依存ライブラリなし。共有ホスティングにそのまま設置可能。

## セットアップ
```bash
mysql -u root -p -e "CREATE DATABASE aiassist CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p aiassist < sql/schema.sql
cp includes/config.sample.php includes/config.php   # → db と ai を編集
php -S localhost:8000
```
ログイン：`admin@example.com` ／ `ai-admin-2026`

## ファイル構成
```
login.php / logout.php   認証
index.php                チャット（会話切替・送信(AJAX)・削除）
includes/ai.php          AI応答エンジン（デモ応答＋LLM呼び出し・サーバー側）
includes/                bootstrap・DB(PDO)・認証・CSRF・ヘルパ
assets/style.css         スタイル
sql/schema.sql           スキーマ＋初期データ
```

## 補足
データはすべて架空のサンプルです。デモモードの応答は簡易ロジックによるもので、実際の生成AIの品質とは異なります。

---
© 2026 鈴木颯（個人事業 / システム開発）
