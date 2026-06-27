<?php
/**
 * SOILIQ — Admin dashboard statistics
 */

declare(strict_types=1);

require_once __DIR__ . '/database.php';

class AdminStats
{
    public static function getDashboard(): array
    {
        $users = (int) Database::fetchOne('SELECT COUNT(*) AS c FROM users WHERE is_active = 1')['c'];
        $farmers = (int) Database::fetchOne("SELECT COUNT(*) AS c FROM users WHERE is_active = 1 AND role = 'farmer'")['c'];
        $admins = (int) Database::fetchOne("SELECT COUNT(*) AS c FROM users WHERE is_active = 1 AND role = 'admin'")['c'];
        $soil = (int) Database::fetchOne('SELECT COUNT(*) AS c FROM soil_scans')['c'];
        $crop = (int) Database::fetchOne('SELECT COUNT(*) AS c FROM crop_scans')['c'];
        $chats = (int) Database::fetchOne('SELECT COUNT(*) AS c FROM chat_messages')['c'];

        return [
            'totals' => [
                'users'         => $users,
                'farmers'       => $farmers,
                'admins'        => $admins,
                'soil_scans'    => $soil,
                'crop_scans'    => $crop,
                'chat_messages' => $chats,
            ],
            'users_overview' => [
                'farmers'       => $farmers,
                'admins'        => $admins,
                'registrations' => self::registrationsByMonth(),
            ],
            'top_pests'     => self::topPestSearches(),
            'top_diseases'  => self::topDetectedDiseases(),
            'top_soil_types'=> self::topSoilTypes(),
            'recent_users'  => Database::fetchAll(
                'SELECT name, email, region, role, created_at, last_login_at
                 FROM users WHERE is_active = 1 ORDER BY created_at DESC LIMIT 10'
            ),
            'recent_soil'   => Database::fetchAll(
                'SELECT s.soil_type, s.health_score, s.created_at, u.name AS farmer
                 FROM soil_scans s JOIN users u ON u.id = s.user_id ORDER BY s.created_at DESC LIMIT 8'
            ),
            'recent_crop'   => Database::fetchAll(
                'SELECT c.crop_name, c.diagnosis, c.severity, c.created_at, u.name AS farmer
                 FROM crop_scans c JOIN users u ON u.id = c.user_id ORDER BY c.created_at DESC LIMIT 8'
            ),
        ];
    }

    private static function registrationsByMonth(): array
    {
        try {
            $rows = Database::fetchAll(
                "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS count
                 FROM users WHERE is_active = 1
                 GROUP BY month ORDER BY month DESC LIMIT 6"
            );
        } catch (Throwable $e) {
            return [];
        }

        return array_reverse(array_map(static fn(array $row) => [
            'month' => $row['month'],
            'count' => (int) $row['count'],
        ], $rows));
    }

    private static function topPestSearches(int $limit = 8): array
    {
        $limit = max(1, min(20, $limit));

        try {
            $rows = Database::fetchAll(
                "SELECT pest_name AS name, COUNT(*) AS count
                 FROM pest_views
                 GROUP BY pest_name
                 ORDER BY count DESC
                 LIMIT {$limit}"
            );
        } catch (Throwable $e) {
            return [];
        }

        return array_map(static fn(array $row) => [
            'name'  => $row['name'],
            'count' => (int) $row['count'],
        ], $rows);
    }

    private static function topDetectedDiseases(int $limit = 8): array
    {
        $limit = max(1, min(20, $limit));

        try {
            $rows = Database::fetchAll(
                "SELECT
                    COALESCE(NULLIF(TRIM(diagnosis), ''), NULLIF(TRIM(disease_type), ''), 'Unknown') AS name,
                    COUNT(*) AS count
                 FROM crop_scans
                 GROUP BY name
                 ORDER BY count DESC
                 LIMIT {$limit}"
            );
        } catch (Throwable $e) {
            return [];
        }

        return array_map(static fn(array $row) => [
            'name'  => $row['name'],
            'count' => (int) $row['count'],
        ], $rows);
    }

    private static function topSoilTypes(int $limit = 8): array
    {
        $limit = max(1, min(20, $limit));

        try {
            $rows = Database::fetchAll(
                "SELECT
                    COALESCE(NULLIF(TRIM(soil_type), ''), 'Unknown') AS name,
                    COUNT(*) AS count,
                    ROUND(AVG(health_score), 1) AS avg_health
                 FROM soil_scans
                 GROUP BY name
                 ORDER BY count DESC
                 LIMIT {$limit}"
            );
        } catch (Throwable $e) {
            return [];
        }

        return array_map(static fn(array $row) => [
            'name'        => $row['name'],
            'count'       => (int) $row['count'],
            'avg_health'  => $row['avg_health'] !== null ? round((float) $row['avg_health'], 1) : null,
        ], $rows);
    }
}
