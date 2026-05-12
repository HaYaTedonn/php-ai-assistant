-- ============================================================
--  業務アシスタントAI  スキーマ + 初期データ（MySQL 8.0）
--  使い方:  mysql -u <user> -p <db> < sql/schema.sql
-- ============================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS messages;
DROP TABLE IF EXISTS conversations;
DROP TABLE IF EXISTS admin_users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE admin_users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  name VARCHAR(100) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE conversations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(120) NOT NULL DEFAULT '新しい会話',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT NOT NULL,
  role ENUM('user','assistant') NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_msg_conv FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
  INDEX idx_conv (conversation_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  初期データ
-- ============================================================
-- ログイン: admin@example.com / ai-admin-2026
INSERT INTO admin_users (email, password_hash, name) VALUES
('admin@example.com', '$2y$12$GW9Xl6C/59CQqBcbhAciyetsjipo8j7BGA0MZr3Pcyj4Gj2QS71r2', '担当者');

INSERT INTO conversations (id, title) VALUES (1, '打合せ日程の調整メール');
INSERT INTO messages (conversation_id, role, body) VALUES
(1,'user','来週の打合せの日程を調整したい'),
(1,'assistant','件名：来週の打合せ日程のご相談\n\n〇〇 様\n\nいつもお世話になっております。\n来週の打合せにつきまして、日程を調整させていただきたくご連絡いたしました。\nご都合のよい日時をいくつかお知らせいただけますでしょうか。\n\n何卒よろしくお願い申し上げます。');
