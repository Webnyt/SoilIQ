<?php
/**
 * SOILIQ — AI Agronomist Chat API
 *
 * POST /api/chat.php          — Send message { message, language, history?, context? }
 * GET  /api/chat.php?action=history — Load chat history
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/chat.php';
require_once __DIR__ . '/lib/user_auth.php';

setCorsHeaders();
Security::initSession();

if (!Security::checkRateLimit($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
    Security::jsonError('Rate limit exceeded', 429);
}

$action = $_GET['action'] ?? 'send';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'history') {
    handleHistory();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'reset') {
    handleReset();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'clear') {
    handleClear();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handleSend();
}

Security::jsonError('Method not allowed', 405);

/**
 * Return chat history.
 */
function handleHistory(): void
{
    $userId = UserAuth::requireLogin();
    $history = ChatService::loadHistory($userId);
    Security::jsonResponse(['success' => true, 'history' => $history]);
}

/**
 * Process incoming chat message.
 */
function handleSend(): void
{
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!Security::validateCsrfToken($csrfToken)) {
        Security::jsonError('Invalid CSRF token', 403);
    }

    $body = getJsonBody();
    $message = trim($body['message'] ?? '');
    $language = Security::sanitize($body['language'] ?? DEFAULT_LANGUAGE);
    $history = is_array($body['history'] ?? null) ? $body['history'] : [];
    $context = is_array($body['context'] ?? null) ? $body['context'] : null;

    if ($message === '') {
        Security::jsonError('Message is required');
    }

    $userId = UserAuth::requireLogin();

    $result = ChatService::sendMessage($message, $language, $history, $context, $userId);

    if (!$result['success']) {
        Security::jsonError($result['error'] ?? 'Chat failed', 500);
    }

    ChatService::saveMessages($message, $result['reply'], $language, $userId);

    Security::jsonResponse([
        'success'  => true,
        'reply'    => $result['reply'],
        'mock'     => $result['mock'] ?? false,
        'provider' => $result['provider'] ?? null,
        'chat_id'  => $result['chat_id'] ?? null,
    ]);
}

/**
 * Reset Snwolley agent conversation thread.
 */
function handleReset(): void
{
    $userId = UserAuth::requireLogin();
    ChatService::resetConversation($userId);
    Security::jsonResponse(['success' => true]);
}

/**
 * Clear chat history and reset Snwolley thread for the current user.
 */
function handleClear(): void
{
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!Security::validateCsrfToken($csrfToken)) {
        Security::jsonError('Invalid CSRF token', 403);
    }

    $userId = UserAuth::requireLogin();
    ChatService::clearHistory($userId);
    Security::jsonResponse(['success' => true]);
}
