<?php
/**
 * SOILIQ — Snwolley API Status
 * GET /api/snwolley.php — shows which APIs are configured
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/snwolley.php';

setCorsHeaders();
header('Content-Type: application/json; charset=utf-8');

echo json_encode([
    'success' => true,
    'snwolley' => Snwolley::status(),
    'usage' => [
        'chat'   => 'POST /api/chat.php — requires SNWOLLEY_AGENT_API_KEY (X-APIKey)',
        'vision' => 'POST /api/analyse.php?type=soil|crop — requires SNWOLLEY_HACKATHON_API_KEY (X-API-Key)',
        'stt'    => 'POST /api/speech.php?action=stt — requires SNWOLLEY_HACKATHON_API_KEY',
        'tts'    => 'POST /api/speech.php?action=tts — requires SNWOLLEY_HACKATHON_API_KEY',
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
