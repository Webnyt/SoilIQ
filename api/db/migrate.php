<?php
/**
 * Run DB migration: roles, drop notifications, seed admin.
 * Usage: php api/db/migrate.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/database.php';

$pdo = Database::getConnection();

try {
    $pdo->exec("ALTER TABLE users ADD COLUMN role ENUM('farmer','admin') NOT NULL DEFAULT 'farmer' AFTER is_active");
    echo "Added role column\n";
} catch (Throwable $e) {
    echo "Role column: already exists or skipped\n";
}

try {
    $pdo->exec('DROP TABLE IF EXISTS notifications');
    echo "Dropped notifications table\n";
} catch (Throwable $e) {
    echo "Notifications drop failed\n";
}

$hash = password_hash('admin123', PASSWORD_DEFAULT);
$stmt = $pdo->prepare(
    'INSERT INTO users (uuid, name, email, password_hash, district, region, role, language)
     VALUES (UUID(), :name, :email, :hash, :district, :region, :role, :lang)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = VALUES(role)'
);
$stmt->execute([
    'name'     => 'SOILIQ Admin',
    'email'    => 'admin@soiliq.app',
    'hash'     => $hash,
    'district' => 'Accra',
    'region'   => 'Greater Accra',
    'role'     => 'admin',
    'lang'     => 'en',
]);

echo "Admin ready: admin@soiliq.app / admin123\n";
