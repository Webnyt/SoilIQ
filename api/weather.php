<?php
/**
 * SOILIQ — Weather API
 * Returns weather data and farming advice for GPS coordinates.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/weather.php';

setCorsHeaders();

if (!Security::checkRateLimit($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
    Security::jsonError('Rate limit exceeded', 429);
}

$lat = isset($_GET['lat']) ? (float) $_GET['lat'] : 6.6885;
$lon = isset($_GET['lon']) ? (float) $_GET['lon'] : -1.6244;

$weather = WeatherService::getWeather($lat, $lon);

Security::jsonResponse([
    'success' => true,
    'weather' => $weather,
    'coordinates' => ['lat' => $lat, 'lon' => $lon],
]);
