<?php
/**
 * SOILIQ — Authentication API
 * Register, login, logout, profile.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/user_auth.php';
require_once __DIR__ . '/lib/migrations.php';

setCorsHeaders();
Security::initSession();

try {
    Migrations::ensure();
} catch (Throwable $e) {
    Security::jsonError(SOILIQ_DEBUG ? $e->getMessage() : 'Database setup failed', 500);
}

$action = $_GET['action'] ?? 'csrf';
$method = $_SERVER['REQUEST_METHOD'];

match ($action) {
    'csrf'     => handleCsrf(),
    'me'       => handleMe(),
    'profile'  => handleMe(),
    'login'    => $method === 'POST' ? handleLogin() : Security::jsonError('Method not allowed', 405),
    'register' => $method === 'POST' ? handleRegister() : Security::jsonError('Method not allowed', 405),
    'logout'   => $method === 'POST' ? handleLogout() : Security::jsonError('Method not allowed', 405),
    'update'   => $method === 'POST' ? handleUpdateProfile() : Security::jsonError('Method not allowed', 405),
    default    => Security::jsonError('Unknown action', 404),
};

function handleCsrf(): void
{
    Security::jsonResponse([
        'success'    => true,
        'csrf_token' => Security::generateCsrfToken(),
    ]);
}

function handleMe(): void
{
    $user = UserAuth::currentUser();
    Security::jsonResponse([
        'success'       => true,
        'authenticated' => $user !== null,
        'user'          => $user,
    ]);
}

function handleLogin(): void
{
    requireCsrf();
    $body = getJsonBody();
    $result = UserAuth::login(trim($body['email'] ?? ''), $body['password'] ?? '');
    if (!$result['success']) {
        Security::jsonError($result['error'] ?? 'Login failed', 401);
    }
    Security::jsonResponse([
        'success'       => true,
        'authenticated' => true,
        'user'          => $result['user'],
    ]);
}

function handleRegister(): void
{
    requireCsrf();
    $body = getJsonBody();

    try {
        $result = UserAuth::register(
            trim($body['name'] ?? ''),
            trim($body['email'] ?? ''),
            $body['password'] ?? '',
            [
                'phone'         => $body['phone'] ?? '',
                'district'      => $body['district'] ?? '',
                'region'        => $body['region'] ?? 'Ashanti',
                'farm_size'     => $body['farm_size'] ?? 0,
                'primary_crops' => $body['primary_crops'] ?? ['maize'],
                'language'      => $body['language'] ?? 'en',
            ]
        );
    } catch (Throwable $e) {
        Security::jsonError(SOILIQ_DEBUG ? $e->getMessage() : 'Registration failed — try again', 500);
    }

    if (!$result['success']) {
        Security::jsonError($result['error'] ?? 'Registration failed');
    }
    Security::jsonResponse([
        'success'       => true,
        'authenticated' => true,
        'user'          => $result['user'],
    ], 201);
}

function handleLogout(): void
{
    requireCsrf();
    UserAuth::logout();
    Security::jsonResponse(['success' => true]);
}

function handleUpdateProfile(): void
{
    requireCsrf();
    $userId = UserAuth::requireLogin();
    $body = getJsonBody();
    $user = UserAuth::updateProfile($userId, $body);
    Security::jsonResponse(['success' => true, 'user' => $user]);
}

function requireCsrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!Security::validateCsrfToken($token)) {
        Security::jsonError('Invalid CSRF token', 403);
    }
}
