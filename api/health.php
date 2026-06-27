<?php
/**
 * SOILIQ — Health Check Endpoint
 * Used by load balancers, uptime monitors, and deployment verification.
 *
 * GET /api/health.php
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/database.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/weather.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$checks = [
    'app'      => ['status' => 'ok', 'version' => APP_VERSION, 'build' => APP_BUILD],
    'database' => ['status' => 'unknown'],
    'uploads'  => ['status' => 'unknown'],
    'claude'   => ['status' => empty(CLAUDE_API_KEY) ? 'not_configured' : 'configured'],
    'snwolley' => [
        'agents'    => ['status' => empty(SNWOLLEY_AGENT_API_KEY) ? 'not_configured' : 'configured'],
        'hackathon' => ['status' => empty(SNWOLLEY_HACKATHON_API_KEY) ? 'not_configured' : 'configured'],
    ],
    'weather'  => ['status' => WeatherService::getWeatherStatus()],
];

try {
    Database::getConnection()->query('SELECT 1');
    $checks['database'] = ['status' => 'ok'];
} catch (Throwable $e) {
    $checks['database'] = ['status' => 'error', 'message' => SOILIQ_DEBUG ? $e->getMessage() : 'Connection failed'];
}

$checks['uploads'] = is_writable(UPLOAD_DIR)
    ? ['status' => 'ok']
    : ['status' => 'error', 'message' => 'Upload directory not writable'];

$allOk = $checks['database']['status'] === 'ok' && $checks['uploads']['status'] === 'ok';

http_response_code($allOk ? 200 : 503);
echo json_encode([
    'success'   => $allOk,
    'service'   => APP_NAME,
    'timestamp' => date('c'),
    'checks'    => $checks,
], JSON_UNESCAPED_UNICODE);
