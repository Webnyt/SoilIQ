<?php
/**
 * SOILIQ — Site analytics logging
 */

declare(strict_types=1);

require_once __DIR__ . '/database.php';

class Analytics
{
    /**
     * Log pests shown on the pest alerts page (one row per pest per view).
     *
     * @param array<int, array<string, mixed>> $risks
     */
    public static function logPestViews(?int $userId, string $region, array $risks): void
    {
        if (!$risks) {
            return;
        }

        try {
            $stmt = Database::getConnection()->prepare(
                'INSERT INTO pest_views (user_id, pest_id, pest_name, region)
                 VALUES (:user_id, :pest_id, :pest_name, :region)'
            );

            foreach ($risks as $pest) {
                $name = trim((string) ($pest['name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $stmt->execute([
                    'user_id'   => $userId,
                    'pest_id'   => (string) ($pest['id'] ?? $name),
                    'pest_name' => $name,
                    'region'    => $region !== '' ? $region : null,
                ]);
            }
        } catch (Throwable $e) {
            if (SOILIQ_DEBUG) {
                error_log('SOILIQ analytics: ' . $e->getMessage());
            }
        }
    }
}
