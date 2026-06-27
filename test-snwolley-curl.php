<?php
declare(strict_types=1);
require __DIR__ . '/api/config.php';

$payload = json_encode([
    'message' => 'Hello',
    'agent'   => SNWOLLEY_AGENT_ID,
    'stream'  => false,
    'chat_id' => null,
]);
$jsonFile = sys_get_temp_dir() . '/soiliq_test.json';
file_put_contents($jsonFile, $payload);

$cmd = sprintf(
    'curl.exe -s -w "\nHTTP%%{http_code}" --connect-timeout 15 --max-time 25 -X POST %s -H "Content-Type: application/json" -H "X-API-Key: %s" -d @%s',
    escapeshellarg(SNWOLLEY_AGENTS_URL),
    SNWOLLEY_AGENT_API_KEY,
    escapeshellarg($jsonFile)
);

$output = shell_exec($cmd);
@unlink($jsonFile);

header('Content-Type: text/plain');
echo "curl.exe result:\n";
echo $output ?: '(empty)';
