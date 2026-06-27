<?php
/**
 * SOILIQ — Snwolley AI Client
 * Npontu Hackathon 2026 — Agents, Vision, STT, TTS
 *
 * Agents API:  X-APIKey  + SNWOLLEY_AGENT_API_KEY
 * Hackathon:    X-API-Key + SNWOLLEY_HACKATHON_API_KEY (STT, TTS, Vision)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

class Snwolley
{
    /** Chat with Snwolley Agents API */
    public static function chat(string $message, string|int|null $chatId = null, ?string $agentId = null): array
    {
        if (empty(SNWOLLEY_AGENT_API_KEY)) {
            return ['success' => false, 'error' => 'Snwolley Agents API key not configured (SNWOLLEY_AGENT_API_KEY)'];
        }

        $payload = [
            'message' => $message,
            'agent'   => (string) ($agentId ?: SNWOLLEY_AGENT_ID),
            'stream'  => false,
            'chat_id' => $chatId !== null ? (string) $chatId : null,
        ];

        $response = self::agentsJsonRequest(SNWOLLEY_AGENTS_URL, $payload);
        if (!$response['success']) {
            return $response;
        }

        $data = $response['data'];
        $content = $data['content'] ?? $data['message'] ?? '';

        if ($content === '') {
            return ['success' => false, 'error' => $data['error'] ?? 'Empty agent response'];
        }

        return [
            'success'  => true,
            'content'  => $content,
            'chat_id'  => isset($data['chat_id']) ? (string) $data['chat_id'] : null,
            'provider' => 'snwolley',
            'raw'      => $data,
        ];
    }

    /** Vision — upload image file (multipart) */
    public static function vision(string $base64, string $mime, string $prompt, ?string $sessionId = null): array
    {
        if (!self::hasHackathonKey()) {
            return [
                'success' => false,
                'error'   => 'Vision requires a hackathon team key (hk_teamXX_...). Your platform key works for chat only.',
            ];
        }

        $ext = self::mimeToExt($mime);
        $tmp = self::writeTempFile($base64, $ext);
        if (!$tmp) {
            return ['success' => false, 'error' => 'Invalid image data'];
        }

        $sessionFields = $sessionId ? ['session_id' => $sessionId] : [];

        // Option A: image file only (hackathon docs)
        $response = self::hackathonMultipart(
            SNWOLLEY_HACKATHON_URL . '/vision',
            $sessionFields,
            'image',
            $tmp,
            $ext
        );

        // Retry with prompt if image-only failed
        if (!$response['success'] && $prompt !== '') {
            $fields = array_merge($sessionFields, ['prompt' => $prompt]);
            $response = self::hackathonMultipart(
                SNWOLLEY_HACKATHON_URL . '/vision',
                $fields,
                'image',
                $tmp,
                $ext
            );
        }

        @unlink($tmp);

        return self::parseVisionResponse($response);
    }

    /** Vision — image URL (JSON body) */
    public static function visionFromUrl(string $imageUrl, string $prompt, ?string $sessionId = null): array
    {
        if (empty(SNWOLLEY_HACKATHON_API_KEY)) {
            return ['success' => false, 'error' => 'Hackathon API key not configured (SNWOLLEY_HACKATHON_API_KEY)'];
        }

        $payload = ['image_url' => $imageUrl, 'prompt' => $prompt];
        if ($sessionId) {
            $payload['session_id'] = $sessionId;
        }

        $response = self::hackathonJsonRequest(SNWOLLEY_HACKATHON_URL . '/vision', $payload);
        return self::parseVisionResponse($response);
    }

    /** Speech-to-text */
    public static function speechToText(string $audioPath, string $language = 'en', ?string $sessionId = null): array
    {
        if (!self::hasHackathonKey()) {
            return [
                'success' => false,
                'error'   => 'Speech requires a hackathon team key (hk_teamXX_...). Your platform key works for chat only.',
            ];
        }

        $fields = ['language' => self::mapLanguage($language)];
        if ($sessionId) {
            $fields['session_id'] = $sessionId;
        }

        $ext = pathinfo($audioPath, PATHINFO_EXTENSION) ?: 'webm';
        $response = self::hackathonMultipart(
            SNWOLLEY_HACKATHON_URL . '/stt',
            $fields,
            'audio',
            $audioPath,
            $ext
        );

        if (!$response['success']) {
            return $response;
        }

        $data = $response['data'];
        $text = trim($data['text'] ?? '');

        if ($text === '') {
            return ['success' => false, 'error' => 'No speech detected'];
        }

        return [
            'success'    => true,
            'text'       => $text,
            'session_id' => $data['session_id'] ?? null,
            'provider'   => 'snwolley',
        ];
    }

    /** Text-to-speech — returns WAV bytes */
    public static function textToSpeech(string $text, ?string $sessionId = null): array
    {
        if (!self::hasHackathonKey()) {
            return [
                'success' => false,
                'error'   => 'TTS requires a hackathon team key (hk_teamXX_...). Your platform key works for chat only.',
            ];
        }

        $payload = ['text' => $text];
        if ($sessionId) {
            $payload['session_id'] = $sessionId;
        }

        $response = self::hackathonBinaryRequest(SNWOLLEY_HACKATHON_URL . '/tts', $payload);
        if (!$response['success']) {
            return $response;
        }

        return [
            'success'      => true,
            'audio'        => $response['body'],
            'content_type' => $response['content_type'] ?? 'audio/wav',
            'provider'     => 'snwolley',
        ];
    }

    /** True when a hackathon team key (hk_team...) is set — required for Vision/STT/TTS */
    public static function hasHackathonKey(): bool
    {
        $key = SNWOLLEY_HACKATHON_API_KEY;
        return $key !== '' && str_starts_with($key, 'hk_team');
    }

    /** Check which Snwolley APIs are configured */
    public static function status(): array
    {
        $hackathon = 'not_configured';
        if (self::hasHackathonKey()) {
            $hackathon = 'configured';
        } elseif (SNWOLLEY_HACKATHON_API_KEY !== '') {
            $hackathon = 'invalid_key';
        }

        return [
            'agents'    => SNWOLLEY_AGENT_API_KEY !== '' ? 'configured' : 'not_configured',
            'hackathon' => $hackathon,
            'note'      => 'Chat uses platform key (kwL_...). Soil scan, voice & vision need hk_teamXX_... team key.',
            'endpoints' => [
                'chat'   => SNWOLLEY_AGENTS_URL,
                'stt'    => SNWOLLEY_HACKATHON_URL . '/stt',
                'tts'    => SNWOLLEY_HACKATHON_URL . '/tts',
                'vision' => SNWOLLEY_HACKATHON_URL . '/vision',
            ],
        ];
    }

    // ─── Agents API (X-APIKey) ───────────────────────────────────────────────

    private static function agentsJsonRequest(string $url, array $payload): array
    {
        // curl.exe is more reliable on Windows/MAMP than PHP cURL
        if (self::preferCurlExe()) {
            $viaExe = self::curlExeJsonPost($url, $payload, SNWOLLEY_AGENT_API_KEY);
            if ($viaExe['success']) {
                return $viaExe;
            }
        }

        $response = self::phpJsonPost($url, $payload, SNWOLLEY_AGENT_API_KEY);
        if ($response['success'] || !self::shouldRetry($response)) {
            return $response;
        }
        return self::curlExeJsonPost($url, $payload, SNWOLLEY_AGENT_API_KEY);
    }

    // ─── Hackathon API (X-API-Key) ─────────────────────────────────────────

    private static function hackathonJsonRequest(string $url, array $payload): array
    {
        if (self::preferCurlExe()) {
            $viaExe = self::curlExeJsonPost($url, $payload, SNWOLLEY_HACKATHON_API_KEY);
            if ($viaExe['success']) {
                return $viaExe;
            }
        }

        $response = self::phpJsonPost($url, $payload, SNWOLLEY_HACKATHON_API_KEY);
        if ($response['success'] || !self::shouldRetry($response)) {
            return $response;
        }
        return self::curlExeJsonPost($url, $payload, SNWOLLEY_HACKATHON_API_KEY);
    }

    private static function hackathonBinaryRequest(string $url, array $payload): array
    {
        if (self::preferCurlExe()) {
            $viaExe = self::curlExeBinaryPost($url, $payload, SNWOLLEY_HACKATHON_API_KEY);
            if ($viaExe['success']) {
                return $viaExe;
            }
        }

        $response = self::phpBinaryPost($url, $payload, SNWOLLEY_HACKATHON_API_KEY);
        if ($response['success'] || !self::shouldRetry($response)) {
            return $response;
        }
        return self::curlExeBinaryPost($url, $payload, SNWOLLEY_HACKATHON_API_KEY);
    }

    private static function hackathonMultipart(
        string $url,
        array $fields,
        string $fileField,
        string $filePath,
        string $ext
    ): array {
        // PHP cURL + CURLFile handles image uploads reliably; curl.exe is fallback only
        $response = self::phpMultipartPost($url, $fields, $fileField, $filePath, $ext, SNWOLLEY_HACKATHON_API_KEY);
        if ($response['success'] || !self::shouldRetryMultipart($response)) {
            return $response;
        }

        if (self::preferCurlExe()) {
            return self::curlExeMultipart($url, $fields, $fileField, $filePath, $ext, SNWOLLEY_HACKATHON_API_KEY);
        }

        return $response;
    }

    // ─── PHP cURL ──────────────────────────────────────────────────────────

    private static function phpJsonPost(string $url, array $payload, string $apiKey): array
    {
        if (!function_exists('curl_init')) {
            return ['success' => false, 'error' => 'PHP cURL extension not available'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => self::authHeaders($apiKey, true),
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
        ]);
        self::applySslOptions($ch);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['success' => false, 'error' => "API request failed: {$error}"];
        }

        return self::parseJsonBody((string) $body, $httpCode);
    }

    private static function phpBinaryPost(string $url, array $payload, string $apiKey): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => self::authHeaders($apiKey, true),
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        self::applySslOptions($ch);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['success' => false, 'error' => "TTS request failed: {$error}"];
        }

        if ($httpCode !== 200 || $body === false || $body === '') {
            $json = json_decode((string) $body, true);
            return ['success' => false, 'error' => is_array($json) ? ($json['error'] ?? 'TTS failed') : 'TTS failed'];
        }

        $ct = (string) $contentType;
        if (str_contains($ct, 'json')) {
            return ['success' => false, 'error' => 'TTS returned JSON instead of audio'];
        }

        return ['success' => true, 'body' => $body, 'content_type' => $ct ?: 'audio/wav'];
    }

    private static function phpMultipartPost(
        string $url,
        array $fields,
        string $fileField,
        string $filePath,
        string $ext,
        string $apiKey
    ): array {
        if (!function_exists('curl_init')) {
            return ['success' => false, 'error' => 'PHP cURL extension not available'];
        }

        if (!is_file($filePath) || filesize($filePath) === 0) {
            return ['success' => false, 'error' => 'Image file missing or empty'];
        }

        $mime = self::extToMime($ext);
        $filename = "{$fileField}." . strtolower($ext);
        // Image field must come first for Snwolley Vision multipart
        $post = [$fileField => new CURLFile($filePath, $mime, $filename)];
        foreach ($fields as $key => $value) {
            $post[$key] = $value;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['X-API-Key: ' . $apiKey],
            CURLOPT_POSTFIELDS     => $post,
            CURLOPT_TIMEOUT        => 90,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        self::applySslOptions($ch);

        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['success' => false, 'error' => "Upload failed: {$error}"];
        }

        return self::parseJsonBody((string) $body, $httpCode);
    }

    // ─── curl.exe fallback (Windows/MAMP) ────────────────────────────────────

    private static function curlExeJsonPost(string $url, array $payload, string $apiKey): array
    {
        $curl = self::findCurlExecutable();
        if (!$curl) {
            return ['success' => false, 'error' => 'curl.exe not found'];
        }

        $jsonFile = tempnam(sys_get_temp_dir(), 'soiliq_');
        if (!$jsonFile) {
            return ['success' => false, 'error' => 'Temp file error'];
        }
        file_put_contents($jsonFile, json_encode($payload));

        $cmd = sprintf(
            '%s -s --connect-timeout 15 --max-time 60 -X POST %s -H "Content-Type: application/json" -H "X-API-Key: %s" -d @%s',
            escapeshellarg($curl),
            escapeshellarg($url),
            $apiKey,
            escapeshellarg($jsonFile)
        );

        $body = function_exists('shell_exec') ? shell_exec($cmd) : null;
        @unlink($jsonFile);

        if ($body === null || trim($body) === '') {
            return ['success' => false, 'error' => 'Snwolley request failed (curl.exe)'];
        }

        return self::parseJsonBody(trim($body), 200);
    }

    private static function curlExeBinaryPost(string $url, array $payload, string $apiKey): array
    {
        $curl = self::findCurlExecutable();
        if (!$curl) {
            return ['success' => false, 'error' => 'curl.exe not found'];
        }

        $jsonFile = tempnam(sys_get_temp_dir(), 'soiliq_');
        $outFile = tempnam(sys_get_temp_dir(), 'soiliq_wav_');
        if (!$jsonFile || !$outFile) {
            return ['success' => false, 'error' => 'Temp file error'];
        }
        file_put_contents($jsonFile, json_encode($payload));

        $cmd = sprintf(
            '%s -s --connect-timeout 15 --max-time 45 -X POST %s -H "Content-Type: application/json" -H "X-API-Key: %s" -d @%s -o %s',
            escapeshellarg($curl),
            escapeshellarg($url),
            $apiKey,
            escapeshellarg($jsonFile),
            escapeshellarg($outFile)
        );

        shell_exec($cmd);
        @unlink($jsonFile);

        $audio = is_file($outFile) ? file_get_contents($outFile) : false;
        @unlink($outFile);

        if ($audio === false || $audio === '') {
            return ['success' => false, 'error' => 'TTS failed (curl.exe)'];
        }

        if (str_starts_with(trim($audio), '{')) {
            $json = json_decode(trim($audio), true);
            return ['success' => false, 'error' => is_array($json) ? ($json['error'] ?? 'TTS failed') : 'TTS failed'];
        }

        return ['success' => true, 'body' => $audio, 'content_type' => 'audio/wav'];
    }

    private static function curlExeMultipart(
        string $url,
        array $fields,
        string $fileField,
        string $filePath,
        string $ext,
        string $apiKey
    ): array {
        $curl = self::findCurlExecutable();
        if (!$curl || !is_file($filePath)) {
            return ['success' => false, 'error' => 'curl.exe not found or image missing'];
        }

        $filePath = str_replace('\\', '/', $filePath);
        $tempFiles = [];

        $fieldArgs = '';
        foreach ($fields as $key => $value) {
            if (str_contains($value, "\n") || strlen($value) > 400) {
                $tmp = tempnam(sys_get_temp_dir(), 'soiliq_f_');
                if ($tmp === false) {
                    continue;
                }
                file_put_contents($tmp, $value);
                $tempFiles[] = $tmp;
                $fieldArgs .= ' -F ' . escapeshellarg("{$key}=@{$tmp}");
            } else {
                $fieldArgs .= ' -F ' . escapeshellarg("{$key}={$value}");
            }
        }

        $mime = self::extToMime($ext);
        $cmd = sprintf(
            '%s -s --connect-timeout 15 --max-time 90 -X POST %s -H %s %s -F %s',
            escapeshellarg($curl),
            escapeshellarg($url),
            escapeshellarg('X-API-Key: ' . $apiKey),
            $fieldArgs,
            escapeshellarg("{$fileField}=@{$filePath};type={$mime}")
        );

        $body = function_exists('shell_exec') ? shell_exec($cmd) : null;

        foreach ($tempFiles as $tmp) {
            @unlink($tmp);
        }

        if ($body === null || trim($body) === '') {
            return ['success' => false, 'error' => 'Vision/STT failed (curl.exe)'];
        }

        return self::parseJsonBody(trim($body), 200);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private static function authHeaders(string $apiKey, bool $json): array
    {
        // Snwolley accepts X-API-Key for both Agents and Hackathon APIs
        $headers = ['X-API-Key: ' . $apiKey, 'X-APIKey: ' . $apiKey];

        if ($json) {
            array_unshift($headers, 'Content-Type: application/json');
        }

        return $headers;
    }

    private static function preferCurlExe(): bool
    {
        return stripos(PHP_OS, 'WIN') !== false
            && self::findCurlExecutable() !== null
            && function_exists('shell_exec');
    }

    private static function parseJsonBody(string $body, int $httpCode): array
    {
        $data = json_decode($body, true);

        if ($httpCode < 200 || $httpCode >= 300 || !is_array($data)) {
            return [
                'success' => false,
                'error'   => is_array($data) ? ($data['error'] ?? "HTTP {$httpCode}") : (trim($body) ?: "HTTP {$httpCode}"),
            ];
        }

        if (isset($data['error']) && ($data['success'] ?? true) === false) {
            return ['success' => false, 'error' => (string) $data['error']];
        }

        return ['success' => true, 'data' => $data];
    }

    private static function parseVisionResponse(array $response): array
    {
        if (!$response['success']) {
            return $response;
        }

        $data = $response['data'];
        $description = $data['description'] ?? $data['text'] ?? '';

        if ($description === '') {
            return ['success' => false, 'error' => $data['error'] ?? 'Empty vision response'];
        }

        return [
            'success'     => true,
            'description' => $description,
            'session_id'  => $data['session_id'] ?? null,
            'provider'    => 'snwolley',
            'raw'         => $data,
        ];
    }

    private static function isMissingImageError(string $error): bool
    {
        $e = strtolower($error);
        return str_contains($e, 'image file')
            || str_contains($e, 'image_url')
            || str_contains($e, 'no valid image');
    }

    private static function shouldRetry(array $response): bool
    {
        $err = strtolower($response['error'] ?? '');
        return str_contains($err, 'timed out')
            || str_contains($err, 'ssl')
            || str_contains($err, 'could not resolve')
            || str_contains($err, 'curl.exe')
            || str_contains($err, 'api key')
            || str_contains($err, 'php curl');
    }

    private static function shouldRetryMultipart(array $response): bool
    {
        if (self::shouldRetry($response)) {
            return true;
        }
        $err = strtolower($response['error'] ?? '');
        return str_contains($err, 'image file')
            || str_contains($err, 'image_url')
            || str_contains($err, 'upload failed');
    }

    private static function writeTempFile(string $base64, string $ext): ?string
    {
        $decoded = base64_decode($base64, true);
        if ($decoded === false) {
            return null;
        }
        $path = sys_get_temp_dir() . '/soiliq_' . uniqid('', true) . ".{$ext}";
        file_put_contents($path, $decoded);
        return $path;
    }

    private static function mimeToExt(string $mime): string
    {
        return match ($mime) {
            'image/png'  => 'png',
            'image/webp' => 'webp',
            default      => 'jpg',
        };
    }

    private static function extToMime(string $ext): string
    {
        return match (strtolower($ext)) {
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'webm' => 'audio/webm',
            'wav'  => 'audio/wav',
            'mp3'  => 'audio/mpeg',
            'ogg'  => 'audio/ogg',
            default => 'application/octet-stream',
        };
    }

    private static function mapLanguage(string $lang): string
    {
        return match ($lang) {
            'twi'     => 'tw',
            'dagbani' => 'dag',
            default   => 'en',
        };
    }

    private static function applySslOptions($ch): void
    {
        if (SOILIQ_DEBUG) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        }
    }

    private static function findCurlExecutable(): ?string
    {
        foreach ([
            'C:\\Windows\\System32\\curl.exe',
            'C:\\Windows\\curl.exe',
            getenv('WINDIR') ? rtrim((string) getenv('WINDIR'), '\\') . '\\System32\\curl.exe' : null,
        ] as $path) {
            if ($path && is_file($path)) {
                return $path;
            }
        }
        return null;
    }
}
