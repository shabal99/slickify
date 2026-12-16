-- Slickify schema (MySQL 8 / MariaDB 10.5+)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  plan VARCHAR(32) NOT NULL DEFAULT 'free',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL,
  name VARCHAR(190) NOT NULL DEFAULT '',
  role ENUM('owner','family') NOT NULL DEFAULT 'family',
  signup_for ENUM('self','family') NOT NULL DEFAULT 'family',
  wants_digest TINYINT(1) NOT NULL DEFAULT 1,
  last_digest_at DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  KEY ix_users_account (account_id),
  CONSTRAINT fk_users_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_login_token (token_hash),
  KEY ix_login_user (user_id, created_at),
  CONSTRAINT fk_login_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS storytellers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NOT NULL,
  birth_year SMALLINT UNSIGNED NOT NULL,
  timezone VARCHAR(64) NOT NULL DEFAULT 'America/Edmonton',
  send_hour TINYINT UNSIGNED NOT NULL DEFAULT 9,
  frequency ENUM('daily','every_other_day','weekly') NOT NULL DEFAULT 'daily',
  status ENUM('active','paused') NOT NULL DEFAULT 'active',
  last_sent_on DATE NULL,
  last_answer_at DATETIME NULL,
  stalled_alert_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_st_account (account_id),
  KEY ix_st_email (email),
  CONSTRAINT fk_st_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  text VARCHAR(500) NOT NULL,
  category ENUM('fact','story','view') NOT NULL,
  era ENUM('early_childhood','childhood','teens','young_adult','building','middle','later','whole_life') NOT NULL,
  type ENUM('library','age_prompt','family','followup','foundation') NOT NULL DEFAULT 'library',
  fact_key VARCHAR(16) NULL,
  requires VARCHAR(32) NULL,
  prompts TEXT NULL,
  min_age TINYINT UNSIGNED NULL,
  easy TINYINT(1) NOT NULL DEFAULT 0,
  storyteller_id INT UNSIGNED NULL,
  submitted_by INT UNSIGNED NULL,
  source_answer_id INT UNSIGNED NULL,
  approved TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_q_text_st (text(190), storyteller_id),
  KEY ix_q_pick (era, category, approved),
  KEY ix_q_st (storyteller_id),
  CONSTRAINT fk_q_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sends (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  storyteller_id INT UNSIGNED NOT NULL,
  era VARCHAR(32) NOT NULL,
  kind ENUM('daily','gentle','extra') NOT NULL DEFAULT 'daily',
  token CHAR(32) NOT NULL,
  emailed TINYINT(1) NOT NULL DEFAULT 1,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_send_token (token),
  KEY ix_send_st (storyteller_id, sent_at),
  CONSTRAINT fk_send_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS send_questions (
  send_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  position TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (send_id, position),
  KEY ix_sq_question (question_id),
  CONSTRAINT fk_sq_send FOREIGN KEY (send_id) REFERENCES sends(id) ON DELETE CASCADE,
  CONSTRAINT fk_sq_q FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS answers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  storyteller_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NULL,
  send_id INT UNSIGNED NULL,
  channel ENUM('email','web','voice','companion') NOT NULL,
  title VARCHAR(190) NULL,
  era VARCHAR(32) NULL,
  added_by INT UNSIGNED NULL,
  text_raw MEDIUMTEXT NULL,
  text_original MEDIUMTEXT NULL,
  edited_at DATETIME NULL,
  ai_polished MEDIUMTEXT NULL,
  ai_enhanced MEDIUMTEXT NULL,
  ai_at DATETIME NULL,
  version_used ENUM('original','polished','enhanced','edited') NOT NULL DEFAULT 'original',
  audio_path VARCHAR(255) NULL,
  transcript_status ENUM('none','pending','done','failed') NOT NULL DEFAULT 'none',
  match_confidence DECIMAL(3,2) NOT NULL DEFAULT 1.00,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_ans_st (storyteller_id, created_at),
  KEY ix_ans_q (question_id),
  CONSTRAINT fk_ans_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE,
  CONSTRAINT fk_ans_q FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE SET NULL,
  CONSTRAINT fk_ans_send FOREIGN KEY (send_id) REFERENCES sends(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  answer_id INT UNSIGNED NOT NULL,
  kind ENUM('image','audio','other') NOT NULL,
  path VARCHAR(255) NOT NULL,
  mime VARCHAR(100) NOT NULL,
  original_name VARCHAR(190) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_media_answer (answer_id),
  CONSTRAINT fk_media_answer FOREIGN KEY (answer_id) REFERENCES answers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  answer_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  kind ENUM('heart','comment') NOT NULL,
  body TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_react_answer (answer_id),
  CONSTRAINT fk_react_answer FOREIGN KEY (answer_id) REFERENCES answers(id) ON DELETE CASCADE,
  CONSTRAINT fk_react_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jobs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(50) NOT NULL,
  payload TEXT NOT NULL,
  status ENUM('pending','running','done','failed') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  run_after DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_error TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_jobs_pick (status, run_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  storyteller_id INT UNSIGNED NOT NULL,
  mode ENUM('voice','text') NOT NULL,
  started_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  seconds INT UNSIGNED NOT NULL DEFAULT 0,
  summary TEXT NULL,
  stories_saved INT UNSIGNED NOT NULL DEFAULT 0,
  processed_at DATETIME NULL,
  KEY ix_conv_st (storyteller_id, started_at),
  CONSTRAINT fk_conv_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversation_turns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT UNSIGNED NOT NULL,
  role ENUM('storyteller','companion') NOT NULL,
  text TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_turn_conv (conversation_id, id),
  CONSTRAINT fk_turn_conv FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS achievements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  storyteller_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  code VARCHAR(40) NOT NULL,
  earned_at DATETIME NOT NULL,
  announced TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_ach_st (storyteller_id, code),
  UNIQUE KEY uq_ach_user (user_id, code),
  CONSTRAINT fk_ach_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE,
  CONSTRAINT fk_ach_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS storyteller_facts (
  storyteller_id INT UNSIGNED NOT NULL,
  fact VARCHAR(16) NOT NULL,
  answer ENUM('yes','no') NOT NULL,
  names TEXT NULL,
  answer_id INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (storyteller_id, fact),
  CONSTRAINT fk_sf_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS protected_details (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  answer_id INT UNSIGNED NOT NULL,
  storyteller_id INT UNSIGNED NOT NULL,
  value TEXT NOT NULL,
  visibility ENUM('only_me','family') NOT NULL DEFAULT 'only_me',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_pd_answer (answer_id),
  CONSTRAINT fk_pd_answer FOREIGN KEY (answer_id) REFERENCES answers(id) ON DELETE CASCADE,
  CONSTRAINT fk_pd_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS known_devices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  storyteller_id INT UNSIGNED NULL,
  device_hash CHAR(64) NOT NULL,
  description VARCHAR(100) NOT NULL DEFAULT '',
  revoke_hash CHAR(64) NULL,
  last_seen_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_kd_user (user_id, device_hash),
  KEY ix_kd_st (storyteller_id, device_hash),
  UNIQUE KEY ux_kd_revoke (revoke_hash),
  CONSTRAINT fk_kd_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_kd_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS storyteller_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  storyteller_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  next_path VARCHAR(255) NOT NULL DEFAULT '',
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_teller_token (token_hash),
  CONSTRAINT fk_teller_token_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS storyteller_access (
  storyteller_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  granted_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (storyteller_id, user_id),
  KEY ix_access_user (user_id),
  CONSTRAINT fk_access_st FOREIGN KEY (storyteller_id) REFERENCES storytellers(id) ON DELETE CASCADE,
  CONSTRAINT fk_access_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inbound_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  to_address VARCHAR(255) NOT NULL DEFAULT '',
  from_address VARCHAR(255) NOT NULL DEFAULT '',
  status VARCHAR(32) NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
