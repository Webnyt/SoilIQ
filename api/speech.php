<?php
/**
 * SOILIQ — Snwolley Speech API Proxy
 *
 * POST /api/speech.php?action=stt  — multipart audio file → JSON { text }
 * POST /api/speech.php?action=tts  — JSON { text } → WAV audio
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/snwolley.php';

setCorsHeaders();
Security::initSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Security::jsonError('Method not allowed', 405);
}

if (!Security::checkRateLimit($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
    Security::jsonError('Rate limit exceeded', 429);
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!Security::validateCsrfToken($csrfToken)) {
    Security::jsonError('Invalid CSRF token', 403);
}

$action = Security::sanitize($_GET['action'] ?? '');

match ($action) {
    'stt' => handleStt(),
    'tts' => handleTts(),
    default => Security::jsonError('Unknown action. Use stt or tts.', 404),
};

/**
 * Speech-to-text from uploaded audio.
 */
function handleStt(): void
{
    if (empty($_FILES['audio']) || $_FILES['audio']['error'] !== UPLOAD_ERR_OK) {
        Security::jsonError('No audio file provided');
    }

    $tmp = $_FILES['audio']['tmp_name'];
    $language = Security::sanitize($_POST['language'] ?? DEFAULT_LANGUAGE);

    $result = Snwolley::speechToText($tmp, $language);

    if (!$result['success']) {
        Security::jsonError($result['error'] ?? 'Speech recognition failed', 500);
    }

    Security::jsonResponse([
        'success'    => true,
        'text'       => $result['text'],
        'provider'   => $result['provider'] ?? 'snwolley',
        'session_id' => $result['session_id'] ?? null,
    ]);
}

/**
 * Text-to-speech — returns WAV binary.
 */
function handleTts(): void
{
    $body = getJsonBody();
    $text = trim($body['text'] ?? '');

    if ($text === '') {
        Security::jsonError('Text is required');
    }

    if (strlen($text) > 2000) {
        Security::jsonError('Text too long for TTS (max 2000 characters)');
    }

    $result = Snwolley::textToSpeech($text);

    if (!$result['success']) {
        Security::jsonError($result['error'] ?? 'Text-to-speech failed', 500);
    }

    header('Content-Type: ' . ($result['content_type'] ?? 'audio/wav'));
    header('Cache-Control: no-store');
    echo $result['audio'];
    exit;
}
