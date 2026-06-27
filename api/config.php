<?php
/**
 * SOILIQ — Application Configuration
 * Central config for database, API keys, security, and app constants.
 */

declare(strict_types=1);

/**
 * Load environment variables from .env file in project root.
 */
(function (): void {
    $envPath = dirname(__DIR__) . '/.env';
    if (!is_readable($envPath)) {
        return;
    }
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value, " \t\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
        }
    }
})();

// Prevent direct access
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'config.php') {
    http_response_code(403);
    exit('Forbidden');
}

// ─── Environment ───────────────────────────────────────────────────────────
define('SOILIQ_ENV', getenv('SOILIQ_ENV') ?: 'development');
define('SOILIQ_DEBUG', SOILIQ_ENV === 'development');

// ─── Database ──────────────────────────────────────────────────────────────
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'soiliq');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// ─── API Keys ──────────────────────────────────────────────────────────────
define('CLAUDE_API_KEY', getenv('CLAUDE_API_KEY') ?: '');
define('CLAUDE_MODEL', getenv('CLAUDE_MODEL') ?: 'claude-sonnet-4-20250514');
define('WEATHER_API_KEY', getenv('WEATHER_API_KEY') ?: '');
define('WEATHER_API_URL', 'https://api.openweathermap.org/data/2.5');

// ─── Snwolley AI (Npontu Hackathon 2026) ───────────────────────────────────
// Chat: kwL_... platform key  |  Vision/STT/TTS: hk_teamXX_... hackathon team key
define('SNWOLLEY_AGENT_API_KEY', getenv('SNWOLLEY_AGENT_API_KEY') ?: '');
define('SNWOLLEY_HACKATHON_API_KEY', getenv('SNWOLLEY_HACKATHON_API_KEY') ?: '');
define('SNWOLLEY_AGENT_ID', getenv('SNWOLLEY_AGENT_ID') ?: '107');
define('SNWOLLEY_AGENTS_URL', 'https://v1.snwolley.ai/v1/chat/completions');
define('SNWOLLEY_HACKATHON_URL', 'https://v1.snwolley.ai/api/v1/hackathon');

// ─── Paths ─────────────────────────────────────────────────────────────────
define('SOILIQ_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', SOILIQ_ROOT . '/api/uploads');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5 MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/webp']);

// ─── Security ───────────────────────────────────────────────────────────────
define('SESSION_LIFETIME', 86400 * 7); // 7 days
define('CSRF_TOKEN_NAME', 'soiliq_csrf');
define('RATE_LIMIT_REQUESTS', 60);
define('RATE_LIMIT_WINDOW', 60); // seconds
define('CORS_ORIGINS', [
    'http://localhost',
    'http://127.0.0.1',
    'http://localhost:8080',
    'http://127.0.0.1:8080',
    'http://localhost:8888',
    'http://127.0.0.1:8888',
]);

// ─── App Constants ─────────────────────────────────────────────────────────
define('APP_NAME', 'SOILIQ');
define('APP_TAGLINE', 'Your AI Farming Companion');
define('APP_VERSION', '1.0.0');
define('APP_BUILD', '5');
define('DEFAULT_LANGUAGE', 'en');
define('SUPPORTED_LANGUAGES', ['en', 'twi', 'dagbani']);

// ─── Timezone ──────────────────────────────────────────────────────────────
date_default_timezone_set('Africa/Accra');

// ─── Error Handling ────────────────────────────────────────────────────────
if (SOILIQ_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}
