<?php
/**
 * SOILIQ — Security Utilities
 * CSRF, rate limiting, input sanitization, and session management.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/database.php';

class Security
{
    /**
     * Generate a cryptographically secure CSRF token.
     */
    public static function generateCsrfToken(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = bin2hex(random_bytes(32));
        $_SESSION[CSRF_TOKEN_NAME] = $token;
        return $token;
    }

    /**
     * Validate a CSRF token from request headers or body.
     */
    public static function validateCsrfToken(?string $token): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $stored = $_SESSION[CSRF_TOKEN_NAME] ?? '';
        return $token !== null && hash_equals($stored, $token);
    }

    /**
     * Sanitize string input.
     */
    public static function sanitize(string $input): string
    {
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Validate and sanitize an email address.
     */
    public static function sanitizeEmail(string $email): ?string
    {
        $email = filter_var(trim($email), FILTER_SANITIZE_EMAIL);
        return filter_var($email, FILTER_VALIDATE_EMAIL) ?: null;
    }

    /**
     * Simple file-based rate limiting by IP.
     */
    public static function checkRateLimit(string $identifier): bool
    {
        $cacheDir = sys_get_temp_dir() . '/soiliq_rate';
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }

        $file = $cacheDir . '/' . md5($identifier);
        $now = time();
        $data = ['count' => 0, 'window_start' => $now];

        if (file_exists($file)) {
            $data = json_decode(file_get_contents($file), true) ?: $data;
            if ($now - $data['window_start'] > RATE_LIMIT_WINDOW) {
                $data = ['count' => 0, 'window_start' => $now];
            }
        }

        $data['count']++;
        file_put_contents($file, json_encode($data));

        return $data['count'] <= RATE_LIMIT_REQUESTS;
    }

    /**
     * Validate uploaded image file.
     */
    public static function validateImageUpload(array $file): array
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['valid' => false, 'error' => 'Upload failed'];
        }

        if ($file['size'] > MAX_UPLOAD_SIZE) {
            return ['valid' => false, 'error' => 'File too large (max 5MB)'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);

        if (!in_array($mime, ALLOWED_IMAGE_TYPES, true)) {
            return ['valid' => false, 'error' => 'Invalid image type'];
        }

        return ['valid' => true, 'mime' => $mime];
    }

    /**
     * Set secure session cookie parameters.
     */
    public static function initSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => SESSION_LIFETIME,
                'path'     => '/',
                'secure'   => isset($_SERVER['HTTPS']),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_start();
        }
    }

    /**
     * Send JSON response with appropriate headers.
     */
    public static function jsonResponse(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /**
     * Send error JSON response.
     */
    public static function jsonError(string $message, int $status = 400): void
    {
        self::jsonResponse(['success' => false, 'error' => $message], $status);
    }
}
