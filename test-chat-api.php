<?php
declare(strict_types=1);
require __DIR__ . '/api/config.php';
require __DIR__ . '/api/lib/chat.php';

header('Content-Type: application/json');
$result = ChatService::sendMessage('What crops grow in Ghana?', 'en', [], [
    'name' => 'Kwame',
    'region' => 'Ashanti',
    'primary_crops' => ['maize'],
]);
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
