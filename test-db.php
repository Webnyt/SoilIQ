<?php
/**
 * Quick database connection test — delete after verifying.
 * Open: http://localhost/test-db.php
 */
declare(strict_types=1);

require_once __DIR__ . '/api/config.php';
require_once __DIR__ . '/api/lib/database.php';

header('Content-Type: application/json; charset=utf-8');

try {
    Database::getConnection()->query('SELECT 1');
    $count = Database::fetchOne('SELECT COUNT(*) AS c FROM users');
    echo json_encode([
        'success' => true,
        'database' => DB_NAME,
        'host' => DB_HOST,
        'port' => DB_PORT,
        'users' => (int) ($count['c'] ?? 0),
        'message' => 'MySQL connected successfully',
    ], JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'error' => SOILIQ_DEBUG ? $e->getMessage() : 'Database connection failed',
        'hint' => 'Start MySQL in MAMP and check .env credentials',
    ], JSON_PRETTY_PRINT);
}
