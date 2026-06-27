<?php
declare(strict_types=1);
require __DIR__ . '/api/lib/snwolley.php';
header('Content-Type: application/json');
$r = Snwolley::chat('What crops grow well in Ghana?', null, SNWOLLEY_AGENT_ID);
echo json_encode([
    'success' => $r['success'] ?? false,
    'provider' => $r['provider'] ?? null,
    'preview' => isset($r['content']) ? substr($r['content'], 0, 200) : ($r['error'] ?? null),
], JSON_PRETTY_PRINT);
