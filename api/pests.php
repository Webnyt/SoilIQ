<?php
/**
 * SOILIQ — Pest Risk API
 * Returns pest risk assessments based on region, crops, season, and weather.
 *
 * GET /api/pests.php?region=Ashanti&crops=maize,cassava&humidity=72&temperature=28&rain_chance=35
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/pests.php';
require_once __DIR__ . '/lib/weather.php';
require_once __DIR__ . '/lib/analytics.php';
require_once __DIR__ . '/lib/user_auth.php';
require_once __DIR__ . '/lib/migrations.php';

setCorsHeaders();
Security::initSession();
Migrations::ensure();

if (!Security::checkRateLimit($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
    Security::jsonError('Rate limit exceeded', 429);
}

$region = Security::sanitize($_GET['region'] ?? 'Ashanti');
$cropsRaw = $_GET['crops'] ?? 'maize';
$crops = array_map('trim', explode(',', $cropsRaw));
$lat = isset($_GET['lat']) ? (float) $_GET['lat'] : null;
$lon = isset($_GET['lon']) ? (float) $_GET['lon'] : null;

$humidity = isset($_GET['humidity']) ? (int) $_GET['humidity'] : null;
$temperature = isset($_GET['temperature']) ? (float) $_GET['temperature'] : null;
$rainChance = isset($_GET['rain_chance']) ? (int) $_GET['rain_chance'] : null;

if ($humidity === null || $temperature === null || $rainChance === null) {
    if ($lat !== null && $lon !== null) {
        $weather = WeatherService::getWeather($lat, $lon);
        $humidity = $humidity ?? ($weather['humidity'] ?? 70);
        $temperature = $temperature ?? ($weather['temperature'] ?? 28);
        $rainChance = $rainChance ?? ($weather['rain_chance'] ?? 30);
    } else {
        $humidity = $humidity ?? 70;
        $temperature = $temperature ?? 28;
        $rainChance = $rainChance ?? 30;
    }
}

$assessment = PestRiskEngine::assess([
    'region'      => $region,
    'crops'       => $crops,
    'season'      => getCurrentSeason(),
    'humidity'    => $humidity,
    'temperature' => $temperature,
    'rain_chance' => $rainChance,
]);

Analytics::logPestViews(
    UserAuth::userId(),
    $region,
    $assessment['risks'] ?? []
);

Security::jsonResponse([
    'success'    => true,
    'assessment' => $assessment,
    'weather'    => [
        'humidity'    => $humidity,
        'temperature' => $temperature,
        'rain_chance' => $rainChance,
    ],
]);
