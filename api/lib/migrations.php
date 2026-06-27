<?php
/**
 * SOILIQ — Auto database migrations (runs once per request via Apache/MySQL).
 */

declare(strict_types=1);

require_once __DIR__ . '/database.php';

class Migrations
{
    private static bool $applied = false;

    /**
     * Ensure auth-related schema exists (role column, admin user).
     */
    public static function ensure(): void
    {
        if (self::$applied) {
            return;
        }

        try {
            $pdo = Database::getConnection();

            $roleCol = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
            if (!$roleCol) {
                $pdo->exec(
                    "ALTER TABLE users ADD COLUMN role ENUM('farmer','admin') NOT NULL DEFAULT 'farmer' AFTER is_active"
                );
            }

            $pdo->exec('DROP TABLE IF EXISTS notifications');

            $pestViews = $pdo->query("SHOW TABLES LIKE 'pest_views'")->fetch();
            if (!$pestViews) {
                $pdo->exec(
                    'CREATE TABLE pest_views (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        user_id INT UNSIGNED DEFAULT NULL,
                        pest_id VARCHAR(80) NOT NULL,
                        pest_name VARCHAR(120) NOT NULL,
                        region VARCHAR(100) DEFAULT NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_pest_views_name (pest_name),
                        INDEX idx_pest_views_created (created_at)
                    ) ENGINE=InnoDB'
                );
            }

            self::ensureAdminUser($pdo);
        } catch (Throwable $e) {
            if (SOILIQ_DEBUG) {
                error_log('SOILIQ migration: ' . $e->getMessage());
            }
        }

        self::$applied = true;
    }

    private static function ensureAdminUser(PDO $pdo): void
    {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => 'admin@soiliq.app']);
        $existing = $stmt->fetch();

        $hash = password_hash('admin123', PASSWORD_DEFAULT);

        if ($existing) {
            $pdo->prepare('UPDATE users SET password_hash = :hash, role = :role WHERE email = :email')
                ->execute(['hash' => $hash, 'role' => 'admin', 'email' => 'admin@soiliq.app']);
            return;
        }

        $pdo->prepare(
            'INSERT INTO users (uuid, name, email, password_hash, district, region, role, language)
             VALUES (UUID(), :name, :email, :hash, :district, :region, :role, :lang)'
        )->execute([
            'name'     => 'SOILIQ Admin',
            'email'    => 'admin@soiliq.app',
            'hash'     => $hash,
            'district' => 'Accra',
            'region'   => 'Greater Accra',
            'role'     => 'admin',
            'lang'     => 'en',
        ]);
    }
}
