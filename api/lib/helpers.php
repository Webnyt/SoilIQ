<?php
/**
 * SOILIQ — Helper Functions
 * Shared utilities for API endpoints.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/security.php';

/**
 * Get JSON request body as associative array.
 */
function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    return is_array($data) ? $data : [];
}

/**
 * Get a required parameter or throw 400 error.
 */
function requireParam(array $data, string $key): mixed
{
    if (!isset($data[$key]) || $data[$key] === '') {
        Security::jsonError("Missing required parameter: {$key}");
    }
    return $data[$key];
}

/**
 * Generate a UUID v4 string.
 */
function generateUuid(): string
{
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/**
 * Format a timestamp for display.
 */
function formatDate(string $datetime, string $format = 'M j, Y'): string
{
    return (new DateTime($datetime))->format($format);
}

/**
 * Get current season based on Ghana climate (Northern/Southern).
 */
function getCurrentSeason(): string
{
    $month = (int) date('n');
    if ($month >= 3 && $month <= 7) {
        return 'major_rainy';
    }
    if ($month >= 9 && $month <= 11) {
        return 'minor_rainy';
    }
    return 'dry';
}

/**
 * Load a JSON data file from api/data/.
 */
function loadDataFile(string $filename): array
{
    $path = SOILIQ_ROOT . '/api/data/' . $filename;
    if (!file_exists($path)) {
        return [];
    }
    return json_decode(file_get_contents($path), true) ?: [];
}

/**
 * Set CORS headers for API responses.
 */
function setCorsHeaders(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (in_array($origin, CORS_ORIGINS, true) || SOILIQ_DEBUG) {
        header("Access-Control-Allow-Origin: {$origin}");
    }
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
    header('Access-Control-Allow-Credentials: true');

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}
