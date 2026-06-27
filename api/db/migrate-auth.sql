-- SOILIQ migration: user roles + remove reminders
USE soiliq;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS role ENUM('farmer','admin') NOT NULL DEFAULT 'farmer' AFTER is_active;

DROP TABLE IF EXISTS notifications;

-- Default admin: admin@soiliq.app / admin123
INSERT INTO users (uuid, name, email, password_hash, district, region, role, language)
VALUES (
  UUID(),
  'SOILIQ Admin',
  'admin@soiliq.app',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  'Accra',
  'Greater Accra',
  'admin',
  'en'
) ON DUPLICATE KEY UPDATE role = 'admin';
