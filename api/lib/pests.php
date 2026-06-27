<?php
/**
 * SOILIQ — Pest Risk Engine
 * Cross-references pests.json with region, crop, season, and weather data.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/helpers.php';

class PestRiskEngine
{
    /**
     * Calculate pest risks for given farm context and weather.
     */
    public static function assess(array $context): array
    {
        $pests = loadDataFile('pests.json');
        $region = $context['region'] ?? 'Ashanti';
        $crops = $context['crops'] ?? ['maize'];
        $season = $context['season'] ?? getCurrentSeason();
        $humidity = (int) ($context['humidity'] ?? 70);
        $temperature = (float) ($context['temperature'] ?? 28);
        $rainChance = (int) ($context['rain_chance'] ?? 30);

        $rainfallLevel = self::rainfallLevel($rainChance);
        $results = [];

        foreach ($pests as $pest) {
            $assessment = self::scorePest($pest, $region, $crops, $season, $humidity, $temperature, $rainfallLevel);
            if ($assessment['score'] >= 25) {
                $results[] = $assessment;
            }
        }

        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);

        return [
            'season'     => $season,
            'region'     => $region,
            'crops'      => $crops,
            'risks'      => $results,
            'total'      => count($results),
            'high_count' => count(array_filter($results, fn($r) => $r['risk_level'] === 'high')),
        ];
    }

    /**
     * Score a single pest against current conditions.
     */
    private static function scorePest(
        array $pest,
        string $region,
        array $crops,
        string $season,
        int $humidity,
        float $temperature,
        string $rainfallLevel
    ): array {
        $score = 0;
        $reasons = [];
        $factors = $pest['risk_factors'] ?? [];

        $regionMatch = self::matchRegion($pest['regions'] ?? [], $region);
        if ($regionMatch) {
            $score += 25;
            $reasons[] = "Common in {$region} region";
        }

        $matchedCrops = array_intersect(
            array_map('strtolower', $crops),
            array_map('strtolower', $pest['crops'] ?? [])
        );
        if (!empty($matchedCrops)) {
            $score += 30;
            $cropList = implode(', ', array_map('ucfirst', $matchedCrops));
            $reasons[] = "Affects your {$cropList} crop(s)";
        }

        if (in_array($season, $pest['seasons'] ?? [], true)) {
            $score += 20;
            $reasons[] = 'Active during current season (' . self::seasonLabel($season) . ')';
        }

        if ($humidity >= ($factors['humidity_min'] ?? 0)) {
            $score += 10;
            $reasons[] = "Humidity ({$humidity}%) favours this pest";
        }

        $tempMin = $factors['temperature_min'] ?? 15;
        $tempMax = $factors['temperature_max'] ?? 40;
        if ($temperature >= $tempMin && $temperature <= $tempMax) {
            $score += 10;
            $reasons[] = "Temperature ({$temperature}°C) is in favourable range";
        }

        $expectedRain = $factors['rainfall'] ?? 'any';
        if ($expectedRain === 'any' || $expectedRain === $rainfallLevel) {
            $score += 5;
            if ($expectedRain !== 'any') {
                $reasons[] = ucfirst($rainfallLevel) . ' rainfall conditions match';
            }
        }

        $riskLevel = self::scoreToLevel($score, $pest['risk_level'] ?? 'medium');

        return [
            'id'                  => $pest['id'],
            'name'                => $pest['name'],
            'name_twi'            => $pest['name_twi'] ?? $pest['name'],
            'risk_level'          => $riskLevel,
            'score'               => min(100, $score),
            'reasons'             => $reasons,
            'symptoms'            => $pest['symptoms'] ?? '',
            'prevention'          => $pest['prevention'] ?? [],
            'organic_treatment'   => $pest['organic_treatment'] ?? '',
            'chemical_treatment'  => $pest['chemical_treatment'] ?? '',
            'affected_crops'      => $pest['crops'] ?? [],
        ];
    }

    /**
     * Convert numeric score to risk level label.
     */
    private static function scoreToLevel(int $score, string $baseLevel): string
    {
        if ($score >= 70) return 'high';
        if ($score >= 50) return 'medium';
        if ($score >= 25) return 'low';
        return 'low';
    }

    /**
     * Match region name flexibly (partial match).
     */
    private static function matchRegion(array $regions, string $region): bool
    {
        $region = strtolower($region);
        foreach ($regions as $r) {
            if (str_contains(strtolower($r), $region) || str_contains($region, strtolower($r))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Classify rainfall from rain chance percentage.
     */
    private static function rainfallLevel(int $rainChance): string
    {
        if ($rainChance >= 60) return 'high';
        if ($rainChance >= 30) return 'moderate';
        return 'low';
    }

    /**
     * Human-readable season label.
     */
    private static function seasonLabel(string $season): string
    {
        return match ($season) {
            'major_rainy' => 'Major rainy season',
            'minor_rainy' => 'Minor rainy season',
            default       => 'Dry season',
        };
    }
}
