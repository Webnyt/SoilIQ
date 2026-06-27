<?php
/**
 * SOILIQ — Run database migrations via browser (development).
 * GET http://localhost/api/migrate.php
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/migrations.php';

header('Content-Type: application/json; charset=utf-8');

if (!SOILIQ_DEBUG) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Migration disabled in production']);
    exit;
}

try {
    Migrations::ensure();
    echo json_encode(['success' => true, 'message' => 'Database migrated. Admin: admin@soiliq.app / admin123']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
