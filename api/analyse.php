<?php
/**
 * SOILIQ — Soil & Crop Analysis API
 * Accepts image uploads, sends to Snwolley Vision (or Claude fallback), returns structured JSON.
 *
 * POST /api/analyse.php?type=soil|crop
 * Body (JSON): { image: base64, mime: "image/jpeg", language: "en", crop_name?: "maize" }
 * Or multipart: image file + type + language
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/analysis.php';
require_once __DIR__ . '/lib/user_auth.php';

setCorsHeaders();
Security::initSession();

$userId = UserAuth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Security::jsonError('Method not allowed', 405);
}

if (!Security::checkRateLimit($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
    Security::jsonError('Rate limit exceeded. Please wait a moment.', 429);
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!Security::validateCsrfToken($csrfToken)) {
    Security::jsonError('Invalid CSRF token', 403);
}

$type = Security::sanitize($_GET['type'] ?? $_POST['type'] ?? 'soil');
if (!in_array($type, ['soil', 'crop'], true)) {
    Security::jsonError('Invalid analysis type. Use soil or crop.');
}

$imageData = extractImageData();
if (!$imageData) {
    Security::jsonError('No valid image provided');
}

$language = Security::sanitize($imageData['language'] ?? DEFAULT_LANGUAGE);
$cropName = isset($imageData['crop_name']) ? Security::sanitize($imageData['crop_name']) : null;

$purpose = $type === 'soil' ? 'soil' : 'crop';
$imagePath = Analysis::saveImage($imageData['base64'], $imageData['mime'], $purpose);

if ($type === 'soil') {
    $result = Analysis::analyzeSoil($imageData['base64'], $imageData['mime'], $language);
    if ($result['success']) {
        $scanId = Analysis::saveSoilScan($result['analysis'], $imagePath, $userId);
        $result['scan_id'] = $scanId;
    }
} else {
    $result = Analysis::analyzeCrop($imageData['base64'], $imageData['mime'], $language, $cropName);
    if ($result['success']) {
        $scanId = Analysis::saveCropScan($result['analysis'], $imagePath, $userId, $cropName);
        $result['scan_id'] = $scanId;
    }
}

if (!$result['success']) {
    Security::jsonError($result['error'] ?? 'Analysis failed', 500);
}

Security::jsonResponse([
    'success'  => true,
    'type'     => $type,
    'analysis' => $result['analysis'],
    'mock'     => $result['mock'] ?? false,
    'provider' => $result['provider'] ?? null,
    'scan_id'  => $result['scan_id'] ?? null,
]);

/**
 * Extract base64 image from JSON body or multipart upload.
 */
function extractImageData(): ?array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (str_contains($contentType, 'multipart/form-data') && !empty($_FILES['image'])) {
        $validation = Security::validateImageUpload($_FILES['image']);
        if (!$validation['valid']) {
            Security::jsonError($validation['error']);
        }

        $base64 = base64_encode(file_get_contents($_FILES['image']['tmp_name']));
        return [
            'base64'    => $base64,
            'mime'      => $validation['mime'],
            'language'  => $_POST['language'] ?? DEFAULT_LANGUAGE,
            'crop_name' => $_POST['crop_name'] ?? null,
        ];
    }

    $body = getJsonBody();

    if (!empty($body['image'])) {
        $mime = $body['mime'] ?? 'image/jpeg';
        if (!in_array($mime, ALLOWED_IMAGE_TYPES, true)) {
            Security::jsonError('Invalid image MIME type');
        }

        $base64 = $body['image'];
        if (str_contains($base64, ',')) {
            $base64 = explode(',', $base64, 2)[1];
        }

        $decoded = base64_decode($base64, true);
        if ($decoded === false || strlen($decoded) > MAX_UPLOAD_SIZE) {
            Security::jsonError('Invalid or oversized image data');
        }

        return [
            'base64'    => $base64,
            'mime'      => $mime,
            'language'  => $body['language'] ?? DEFAULT_LANGUAGE,
            'crop_name' => $body['crop_name'] ?? null,
        ];
    }

    return null;
}
