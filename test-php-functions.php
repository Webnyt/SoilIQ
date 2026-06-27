<?php
declare(strict_types=1);
header('Content-Type: application/json');
echo json_encode([
    'shell_exec_enabled' => function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true),
    'curl_enabled' => function_exists('curl_init'),
    'disable_functions' => ini_get('disable_functions'),
]);
