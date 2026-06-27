<?php
/**
 * SOILIQ — Crop Calendar API
 * Returns planting/harvest calendar with current-month highlights.
 *
 * GET /api/calendar.php?crops=maize,cassava
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/helpers.php';

setCorsHeaders();

if (!Security::checkRateLimit($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
    Security::jsonError('Rate limit exceeded', 429);
}

$calendar = loadDataFile('crop_calendar.json');
$cropsFilter = isset($_GET['crops'])
    ? array_map('strtolower', array_map('trim', explode(',', $_GET['crops'])))
    : null;

$currentMonth = (int) date('n');
$monthNames = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

$entries = [];
foreach ($calendar as $key => $crop) {
    if ($cropsFilter && !in_array(strtolower($key), $cropsFilter, true)) {
        continue;
    }

    $plantingMonths = $crop['planting_months'] ?? [];
    $harvestMonths = $crop['harvest_months'] ?? [];

    $status = 'inactive';
    $action = null;
    if (in_array($currentMonth, $plantingMonths, true)) {
        $status = 'planting';
        $action = 'plant';
    } elseif (in_array($currentMonth, $harvestMonths, true)) {
        $status = 'harvest';
        $action = 'harvest';
    }

    $entries[] = [
        'id'              => $key,
        'name'            => $crop['name'],
        'planting_months' => $plantingMonths,
        'harvest_months'  => $harvestMonths,
        'planting_labels' => array_map(fn($m) => $monthNames[$m], $plantingMonths),
        'harvest_labels'  => array_map(fn($m) => $monthNames[$m], $harvestMonths),
        'duration_days'   => $crop['duration_days'] ?? 90,
        'notes'           => $crop['notes'] ?? '',
        'current_status'  => $status,
        'current_action'  => $action,
    ];
}

usort($entries, function ($a, $b) {
    $priority = ['planting' => 0, 'harvest' => 1, 'inactive' => 2];
    return ($priority[$a['current_status']] ?? 3) <=> ($priority[$b['current_status']] ?? 3);
});

Security::jsonResponse([
    'success'       => true,
    'current_month' => $currentMonth,
    'current_label' => $monthNames[$currentMonth],
    'season'        => getCurrentSeason(),
    'crops'         => $entries,
]);
