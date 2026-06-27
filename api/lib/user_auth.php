<?php
/**
 * SOILIQ — User authentication helpers
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/security.php';

class UserAuth
{
    public static function register(string $name, string $email, string $password, array $extra = []): array
    {
        $email = Security::sanitizeEmail($email);
        if (!$email) {
            return ['success' => false, 'error' => 'Valid email is required'];
        }

        $name = trim($name);
        if (strlen($name) < 2) {
            return ['success' => false, 'error' => 'Name must be at least 2 characters'];
        }

        if (strlen($password) < 6) {
            return ['success' => false, 'error' => 'Password must be at least 6 characters'];
        }

        $exists = Database::fetchOne('SELECT id FROM users WHERE email = :email', ['email' => $email]);
        if ($exists) {
            return ['success' => false, 'error' => 'An account with this email already exists'];
        }

        $uuid = self::uuid();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $crops = json_encode($extra['primary_crops'] ?? ['maize']);

        Database::query(
            'INSERT INTO users (uuid, name, email, password_hash, phone, district, region, farm_size, primary_crops, language, role)
             VALUES (:uuid, :name, :email, :hash, :phone, :district, :region, :farm_size, :crops, :lang, :role)',
            [
                'uuid'     => $uuid,
                'name'     => Security::sanitize($name),
                'email'    => $email,
                'hash'     => $hash,
                'phone'    => Security::sanitize($extra['phone'] ?? ''),
                'district' => Security::sanitize($extra['district'] ?? ''),
                'region'   => Security::sanitize($extra['region'] ?? 'Ashanti'),
                'farm_size'=> (float) ($extra['farm_size'] ?? 0),
                'crops'    => $crops,
                'lang'     => Security::sanitize($extra['language'] ?? 'en'),
                'role'     => 'farmer',
            ]
        );

        $userId = (int) Database::lastInsertId();
        self::loginSession($userId);

        return ['success' => true, 'user' => self::findById($userId)];
    }

    public static function login(string $email, string $password): array
    {
        $email = Security::sanitizeEmail($email);
        if (!$email) {
            return ['success' => false, 'error' => 'Valid email is required'];
        }

        $row = Database::fetchOne(
            'SELECT id, password_hash, is_active FROM users WHERE email = :email LIMIT 1',
            ['email' => $email]
        );

        if (!$row || !(int) $row['is_active']) {
            return ['success' => false, 'error' => 'Invalid email or password'];
        }

        if (empty($row['password_hash']) || !password_verify($password, $row['password_hash'])) {
            return ['success' => false, 'error' => 'Invalid email or password'];
        }

        self::loginSession((int) $row['id']);

        Database::query(
            'UPDATE users SET last_login_at = NOW() WHERE id = :id',
            ['id' => (int) $row['id']]
        );

        return ['success' => true, 'user' => self::findById((int) $row['id'])];
    }

    public static function logout(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        unset($_SESSION['user_id'], $_SESSION['user_role']);
    }

    public static function userId(): ?int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $id = $_SESSION['user_id'] ?? null;
        return $id ? (int) $id : null;
    }

    public static function isAdmin(): bool
    {
        return self::userRole() === 'admin';
    }

    public static function userRole(): ?string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return $_SESSION['user_role'] ?? null;
    }

    public static function requireLogin(): int
    {
        $id = self::userId();
        if (!$id) {
            Security::jsonError('Login required', 401);
        }
        return $id;
    }

    public static function requireAdmin(): int
    {
        $id = self::requireLogin();
        if (!self::isAdmin()) {
            Security::jsonError('Admin access required', 403);
        }
        return $id;
    }

    public static function currentUser(): ?array
    {
        $id = self::userId();
        return $id ? self::findById($id) : null;
    }

    public static function findById(int $id): ?array
    {
        try {
            $row = Database::fetchOne(
                'SELECT id, uuid, name, email, phone, district, region, farm_size, primary_crops, language, avatar_url, role, created_at
                 FROM users WHERE id = :id AND is_active = 1',
                ['id' => $id]
            );
        } catch (Exception $e) {
            return null;
        }

        return $row ? self::formatUser($row) : null;
    }

    public static function updateProfile(int $userId, array $data): ?array
    {
        Database::query(
            'UPDATE users SET name=:name, phone=:phone, district=:district, region=:region,
             farm_size=:farm_size, primary_crops=:crops, language=:lang, avatar_url=:avatar
             WHERE id=:id',
            [
                'id'      => $userId,
                'name'    => Security::sanitize($data['name'] ?? ''),
                'phone'   => Security::sanitize($data['phone'] ?? ''),
                'district'=> Security::sanitize($data['district'] ?? ''),
                'region'  => Security::sanitize($data['region'] ?? 'Ashanti'),
                'farm_size' => (float) ($data['farm_size'] ?? 0),
                'crops'   => json_encode($data['primary_crops'] ?? []),
                'lang'    => Security::sanitize($data['language'] ?? 'en'),
                'avatar'  => $data['avatar_url'] ?? null,
            ]
        );

        return self::findById($userId);
    }

    public static function getAdminStats(): array
    {
        $users = (int) Database::fetchOne('SELECT COUNT(*) AS c FROM users WHERE is_active = 1')['c'];
        $farmers = (int) Database::fetchOne("SELECT COUNT(*) AS c FROM users WHERE is_active = 1 AND role = 'farmer'")['c'];
        $soil = (int) Database::fetchOne('SELECT COUNT(*) AS c FROM soil_scans')['c'];
        $crop = (int) Database::fetchOne('SELECT COUNT(*) AS c FROM crop_scans')['c'];
        $chats = (int) Database::fetchOne('SELECT COUNT(*) AS c FROM chat_messages')['c'];

        $recentUsers = Database::fetchAll(
            'SELECT name, email, region, role, created_at, last_login_at FROM users WHERE is_active = 1 ORDER BY created_at DESC LIMIT 10'
        );

        $recentSoil = Database::fetchAll(
            'SELECT s.soil_type, s.health_score, s.created_at, u.name AS farmer
             FROM soil_scans s JOIN users u ON u.id = s.user_id ORDER BY s.created_at DESC LIMIT 8'
        );

        $recentCrop = Database::fetchAll(
            'SELECT c.crop_name, c.diagnosis, c.severity, c.created_at, u.name AS farmer
             FROM crop_scans c JOIN users u ON u.id = c.user_id ORDER BY c.created_at DESC LIMIT 8'
        );

        return [
            'totals' => [
                'users'       => $users,
                'farmers'     => $farmers,
                'soil_scans'  => $soil,
                'crop_scans'  => $crop,
                'chat_messages' => $chats,
            ],
            'recent_users' => $recentUsers,
            'recent_soil'  => $recentSoil,
            'recent_crop'  => $recentCrop,
        ];
    }

    private static function loginSession(int $userId): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $row = Database::fetchOne('SELECT role FROM users WHERE id = :id', ['id' => $userId]);
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_role'] = $row['role'] ?? 'farmer';
        Security::generateCsrfToken();
    }

    private static function formatUser(array $row): array
    {
        $role = $row['role'] ?? 'farmer';
        return [
            'id'            => (int) $row['id'],
            'uuid'          => $row['uuid'],
            'name'          => $row['name'],
            'email'         => $row['email'] ?? null,
            'phone'         => $row['phone'],
            'district'      => $row['district'],
            'region'        => $row['region'],
            'farm_size'     => (float) ($row['farm_size'] ?? 0),
            'primary_crops' => json_decode($row['primary_crops'] ?? '[]', true) ?: [],
            'language'      => $row['language'] ?? 'en',
            'avatar_url'    => $row['avatar_url'],
            'role'          => $role,
            'is_admin'      => $role === 'admin',
            'created_at'    => $row['created_at'] ?? null,
        ];
    }

    private static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
