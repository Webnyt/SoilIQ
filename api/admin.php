<?php
/**
 * SOILIQ — Admin Dashboard API
 * GET /api/admin.php — stats (admin only)
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/user_auth.php';
require_once __DIR__ . '/lib/migrations.php';
require_once __DIR__ . '/lib/admin_stats.php';

setCorsHeaders();
Security::initSession();

Migrations::ensure();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    Security::jsonError('Method not allowed', 405);
}

UserAuth::requireAdmin();

try {
    $stats = AdminStats::getDashboard();
    Security::jsonResponse(['success' => true, 'stats' => $stats]);
} catch (Throwable $e) {
    Security::jsonError(SOILIQ_DEBUG ? $e->getMessage() : 'Failed to load admin data', 500);
}
