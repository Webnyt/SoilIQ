-- SOILIQ Database Schema
-- MySQL 8+ | Character set: utf8mb4
-- Run: mysql -u root -p < api/db/schema.sql

CREATE DATABASE IF NOT EXISTS soiliq
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE soiliq;

-- ─── Users ─────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid          CHAR(36) NOT NULL UNIQUE,
  name          VARCHAR(120) NOT NULL,
  phone         VARCHAR(20) DEFAULT NULL,
  email         VARCHAR(180) DEFAULT NULL UNIQUE,
  password_hash VARCHAR(255) DEFAULT NULL,
  district      VARCHAR(100) DEFAULT NULL,
  region        VARCHAR(100) DEFAULT NULL,
  farm_size     DECIMAL(10,2) DEFAULT NULL COMMENT 'Acres',
  primary_crops JSON DEFAULT NULL,
  language      VARCHAR(10) NOT NULL DEFAULT 'en',
  avatar_url    VARCHAR(500) DEFAULT NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  role          ENUM('farmer','admin') NOT NULL DEFAULT 'farmer',
  last_login_at DATETIME DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_users_region (region),
  INDEX idx_users_phone (phone),
  INDEX idx_users_language (language)
) ENGINE=InnoDB;

-- ─── Farms ─────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS farms (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  name        VARCHAR(120) NOT NULL,
  location    VARCHAR(255) DEFAULT NULL,
  latitude    DECIMAL(10,7) DEFAULT NULL,
  longitude   DECIMAL(10,7) DEFAULT NULL,
  size_acres  DECIMAL(10,2) DEFAULT NULL,
  soil_type   VARCHAR(80) DEFAULT NULL,
  crops       JSON DEFAULT NULL,
  is_primary  TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_farms_user (user_id),
  INDEX idx_farms_location (latitude, longitude)
) ENGINE=InnoDB;

-- ─── Soil Scans ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS soil_scans (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  farm_id         INT UNSIGNED DEFAULT NULL,
  image_path      VARCHAR(500) DEFAULT NULL,
  soil_type       VARCHAR(80) DEFAULT NULL,
  texture         VARCHAR(80) DEFAULT NULL,
  color           VARCHAR(60) DEFAULT NULL,
  moisture_pct    DECIMAL(5,2) DEFAULT NULL,
  organic_matter  DECIMAL(5,2) DEFAULT NULL,
  drainage        VARCHAR(40) DEFAULT NULL,
  health_score    TINYINT UNSIGNED DEFAULT NULL,
  npk_ratio       VARCHAR(20) DEFAULT NULL,
  deficiencies    JSON DEFAULT NULL,
  recommended_crops JSON DEFAULT NULL,
  fertilizer      VARCHAR(255) DEFAULT NULL,
  suggestions     JSON DEFAULT NULL,
  confidence      DECIMAL(5,2) DEFAULT NULL,
  raw_response    JSON DEFAULT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (farm_id) REFERENCES farms(id) ON DELETE SET NULL,
  INDEX idx_soil_scans_user (user_id),
  INDEX idx_soil_scans_created (created_at)
) ENGINE=InnoDB;

-- ─── Crop Scans (Plant Doctor) ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS crop_scans (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id           INT UNSIGNED NOT NULL,
  farm_id           INT UNSIGNED DEFAULT NULL,
  crop_name         VARCHAR(80) DEFAULT NULL,
  image_path        VARCHAR(500) DEFAULT NULL,
  diagnosis         VARCHAR(255) DEFAULT NULL,
  disease_type      VARCHAR(80) DEFAULT NULL,
  severity          ENUM('low','medium','high','critical') DEFAULT 'low',
  confidence        DECIMAL(5,2) DEFAULT NULL,
  organic_treatment TEXT DEFAULT NULL,
  chemical_treatment TEXT DEFAULT NULL,
  urgency           ENUM('monitor','treat_soon','urgent') DEFAULT 'monitor',
  raw_response      JSON DEFAULT NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (farm_id) REFERENCES farms(id) ON DELETE SET NULL,
  INDEX idx_crop_scans_user (user_id),
  INDEX idx_crop_scans_severity (severity)
) ENGINE=InnoDB;

-- ─── Weather History ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS weather_history (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED DEFAULT NULL,
  latitude      DECIMAL(10,7) NOT NULL,
  longitude     DECIMAL(10,7) NOT NULL,
  temperature   DECIMAL(5,2) DEFAULT NULL,
  humidity      TINYINT UNSIGNED DEFAULT NULL,
  wind_speed    DECIMAL(5,2) DEFAULT NULL,
  rain_chance   TINYINT UNSIGNED DEFAULT NULL,
  conditions    VARCHAR(80) DEFAULT NULL,
  forecast      JSON DEFAULT NULL,
  farming_advice TEXT DEFAULT NULL,
  recorded_at   DATETIME NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_weather_coords (latitude, longitude),
  INDEX idx_weather_recorded (recorded_at)
) ENGINE=InnoDB;

-- ─── Chat Messages ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS chat_messages (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  role       ENUM('user','assistant','system') NOT NULL,
  content    TEXT NOT NULL,
  language   VARCHAR(10) NOT NULL DEFAULT 'en',
  tokens     INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_chat_user (user_id),
  INDEX idx_chat_created (created_at)
) ENGINE=InnoDB;

-- ─── Recommendations ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS recommendations (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  type        ENUM('soil','crop','weather','pest','general') NOT NULL,
  title       VARCHAR(200) NOT NULL,
  body        TEXT NOT NULL,
  priority    ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  is_read     TINYINT(1) NOT NULL DEFAULT 0,
  expires_at  DATETIME DEFAULT NULL,
  metadata    JSON DEFAULT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_recommendations_user (user_id),
  INDEX idx_recommendations_type (type),
  INDEX idx_recommendations_unread (user_id, is_read)
) ENGINE=InnoDB;

-- ─── Uploads ───────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS uploads (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED DEFAULT NULL,
  filename     VARCHAR(255) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  mime_type    VARCHAR(80) NOT NULL,
  file_size    INT UNSIGNED NOT NULL,
  file_path    VARCHAR(500) NOT NULL,
  purpose      ENUM('soil','crop','avatar','other') NOT NULL DEFAULT 'other',
  is_processed TINYINT(1) NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_uploads_user (user_id),
  INDEX idx_uploads_purpose (purpose)
) ENGINE=InnoDB;

-- ─── Sessions ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS sessions (
  id           VARCHAR(128) PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  ip_address   VARCHAR(45) DEFAULT NULL,
  user_agent   VARCHAR(500) DEFAULT NULL,
  csrf_token   VARCHAR(64) DEFAULT NULL,
  expires_at   DATETIME NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_sessions_user (user_id),
  INDEX idx_sessions_expires (expires_at)
) ENGINE=InnoDB;

-- ─── Pest view analytics (pest alert page lookups) ─────────────────────────
CREATE TABLE IF NOT EXISTS pest_views (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED DEFAULT NULL,
  pest_id    VARCHAR(80) NOT NULL,
  pest_name  VARCHAR(120) NOT NULL,
  region     VARCHAR(100) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pest_views_name (pest_name),
  INDEX idx_pest_views_created (created_at)
) ENGINE=InnoDB;

-- ─── Seed admin (password set via api/db/migrate.php) ───────────────────────
-- Default admin after migrate: admin@soiliq.app / admin123
