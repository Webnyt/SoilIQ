<?php
/**
 * SOILIQ — Weather API Client
 * Live weather via Open-Meteo (free, no key) or OpenWeatherMap if WEATHER_API_KEY is set.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

class WeatherService
{
    /**
     * Get current weather and forecast for coordinates.
     */
    public static function getWeather(float $lat, float $lon): array
    {
        if (!empty(WEATHER_API_KEY)) {
            $data = self::getOpenWeatherMap($lat, $lon);
            if ($data !== null) {
                return $data;
            }
        }

        $data = self::getOpenMeteo($lat, $lon);
        if ($data !== null) {
            return $data;
        }

        return self::getMockWeather($lat, $lon);
    }

    /**
     * Open-Meteo — free, no API key (default live provider).
     */
    private static function getOpenMeteo(float $lat, float $lon): ?array
    {
        $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
            'latitude'   => $lat,
            'longitude'  => $lon,
            'current'    => 'temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m',
            'hourly'     => 'temperature_2m,precipitation_probability,weather_code',
            'forecast_days' => 2,
            'timezone'   => 'Africa/Accra',
        ]);

        $json = self::fetch($url);
        if (!$json || !isset($json['current'])) {
            return null;
        }

        $current = $json['current'];
        $code = (int) ($current['weather_code'] ?? 0);
        $forecastItems = [];

        if (isset($json['hourly']['time'], $json['hourly']['temperature_2m'])) {
            $times = $json['hourly']['time'];
            $temps = $json['hourly']['temperature_2m'];
            $pops = $json['hourly']['precipitation_probability'] ?? [];
            $codes = $json['hourly']['weather_code'] ?? [];

            $step = 3;
            $count = min(8, count($times));
            for ($i = 0; $i < $count; $i += $step) {
                $fcCode = (int) ($codes[$i] ?? 0);
                $desc = self::wmoDescription($fcCode);
                $forecastItems[] = [
                    'time'        => date('D H:i', strtotime($times[$i])),
                    'temperature' => (int) round($temps[$i]),
                    'rain_chance' => (int) ($pops[$i] ?? 0),
                    'conditions'  => $desc,
                    'icon'        => self::wmoIcon($fcCode),
                ];
            }
        }

        $rainChance = $forecastItems[0]['rain_chance'] ?? 0;
        $conditions = self::wmoDescription($code);

        $data = [
            'temperature' => (int) round($current['temperature_2m']),
            'feels_like'  => (int) round($current['apparent_temperature'] ?? $current['temperature_2m']),
            'humidity'    => (int) ($current['relative_humidity_2m'] ?? 0),
            'wind_speed'  => round($current['wind_speed_10m'] ?? 0, 1),
            'conditions'  => $conditions,
            'icon'        => self::wmoIcon($code),
            'rain_chance' => $rainChance,
            'forecast'    => $forecastItems,
            'provider'    => 'open-meteo',
            'mock'        => false,
        ];

        $data['farming_advice'] = self::generateFarmingAdvice($data);
        $data['advice_tips'] = self::generateAdviceTips($data);
        return $data;
    }

    /**
     * OpenWeatherMap — optional when WEATHER_API_KEY is configured.
     */
    private static function getOpenWeatherMap(float $lat, float $lon): ?array
    {
        $currentUrl = WEATHER_API_URL . "/weather?lat={$lat}&lon={$lon}&appid=" . WEATHER_API_KEY . '&units=metric';
        $forecastUrl = WEATHER_API_URL . "/forecast?lat={$lat}&lon={$lon}&appid=" . WEATHER_API_KEY . '&units=metric&cnt=8';

        $current = self::fetch($currentUrl);
        $forecast = self::fetch($forecastUrl);

        if (!$current || isset($current['cod']) && (int) $current['cod'] !== 200) {
            return null;
        }

        $data = self::formatOpenWeatherData($current, $forecast);
        $data['provider'] = 'openweathermap';
        $data['mock'] = false;
        return $data;
    }

    /**
     * Generate farming advice from weather conditions.
     */
    public static function generateFarmingAdvice(array $weather): string
    {
        $temp = $weather['temperature'] ?? 28;
        $humidity = $weather['humidity'] ?? 70;
        $rainChance = $weather['rain_chance'] ?? 0;
        $conditions = strtolower($weather['conditions'] ?? '');

        $advice = [];

        if ($rainChance > 70) {
            $advice[] = 'Heavy rain expected — delay fertilizer application and protect seedlings.';
        } elseif ($rainChance > 40) {
            $advice[] = 'Moderate rain likely — good day for transplanting if soil drains well.';
        } elseif ($rainChance < 20 && $temp > 32) {
            $advice[] = 'Hot and dry — water crops early morning or evening to reduce evaporation.';
        } else {
            $advice[] = 'Good conditions for field work and planting today.';
        }

        if ($humidity > 85) {
            $advice[] = 'High humidity — monitor crops for fungal diseases.';
        }

        if (str_contains($conditions, 'storm') || str_contains($conditions, 'thunder')) {
            $advice[] = 'Storm warning — secure farm tools and avoid open fields.';
        }

        return implode(' ', $advice);
    }

    /**
     * Generate structured farming advice tips with icons and types.
     */
    public static function generateAdviceTips(array $weather): array
    {
        $tips = [];
        $temp = $weather['temperature'] ?? 28;
        $humidity = $weather['humidity'] ?? 70;
        $rainChance = $weather['rain_chance'] ?? 0;
        $conditions = strtolower($weather['conditions'] ?? '');
        $wind = $weather['wind_speed'] ?? 0;

        if ($rainChance > 70) {
            $tips[] = ['type' => 'rain', 'icon' => '🌧️', 'text' => 'Heavy rain expected — delay fertilizer and protect seedlings.'];
        } elseif ($rainChance > 40) {
            $tips[] = ['type' => 'rain', 'icon' => '🌦️', 'text' => 'Moderate rain likely — good day for transplanting if soil drains well.'];
        } elseif ($rainChance < 20 && $temp > 32) {
            $tips[] = ['type' => 'water', 'icon' => '💧', 'text' => 'Hot and dry — water crops early morning or evening.'];
        } else {
            $tips[] = ['type' => 'planting', 'icon' => '🌱', 'text' => 'Good conditions for field work and planting today.'];
        }

        if ($humidity > 85) {
            $tips[] = ['type' => 'fungal', 'icon' => '🍄', 'text' => 'High humidity — high fungal disease risk. Scout crops daily.'];
        }

        if (str_contains($conditions, 'storm') || str_contains($conditions, 'thunder')) {
            $tips[] = ['type' => 'storm', 'icon' => '⛈️', 'text' => 'Storm warning — secure tools and avoid open fields.'];
        }

        if ($rainChance > 50 && $humidity > 75) {
            $tips[] = ['type' => 'fertilizer', 'icon' => '🧪', 'text' => 'Delay fertilizer — rain will wash nutrients away.'];
        }

        if ($temp >= 20 && $temp <= 30 && $rainChance >= 30 && $rainChance <= 60) {
            $tips[] = ['type' => 'planting', 'icon' => '✅', 'text' => 'Safe planting day — soil moisture and temperature are favourable.'];
        }

        if ($wind > 8) {
            $tips[] = ['type' => 'wind', 'icon' => '🌬️', 'text' => 'Strong wind — avoid spraying pesticides today.'];
        }

        $forecast = $weather['forecast'] ?? [];
        $tomorrowRain = $forecast[2]['rain_chance'] ?? $forecast[1]['rain_chance'] ?? null;
        if ($tomorrowRain !== null && $tomorrowRain > 60) {
            $tips[] = ['type' => 'water', 'icon' => '🚿', 'text' => 'Rain tomorrow — water crops today if soil is dry.'];
        }

        return $tips;
    }

    /**
     * HTTP GET with cURL fallback (reliable on Windows/MAMP).
     */
    private static function fetch(string $url): ?array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            ]);
            if (SOILIQ_DEBUG) {
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            }
            $response = curl_exec($ch);
            curl_close($ch);
        } else {
            $response = @file_get_contents($url);
        }

        if ($response === false || $response === '') {
            return null;
        }

        $data = json_decode($response, true);
        return is_array($data) ? $data : null;
    }

    private static function formatOpenWeatherData(array $current, ?array $forecast): array
    {
        $forecastItems = [];
        if ($forecast && isset($forecast['list'])) {
            foreach ($forecast['list'] as $item) {
                $forecastItems[] = [
                    'time'        => date('D H:i', $item['dt']),
                    'temperature' => round($item['main']['temp']),
                    'rain_chance' => round(($item['pop'] ?? 0) * 100),
                    'conditions'  => $item['weather'][0]['description'] ?? '',
                    'icon'        => $item['weather'][0]['icon'] ?? '01d',
                ];
            }
        }

        $rainChance = $forecastItems[0]['rain_chance'] ?? 0;

        $data = [
            'temperature' => round($current['main']['temp']),
            'feels_like'  => round($current['main']['feels_like']),
            'humidity'    => $current['main']['humidity'],
            'wind_speed'  => round($current['wind']['speed'] ?? 0, 1),
            'conditions'  => $current['weather'][0]['description'] ?? 'Clear',
            'icon'        => $current['weather'][0]['icon'] ?? '01d',
            'rain_chance' => $rainChance,
            'forecast'    => $forecastItems,
        ];

        $data['farming_advice'] = self::generateFarmingAdvice($data);
        $data['advice_tips'] = self::generateAdviceTips($data);
        return $data;
    }

    /** WMO weather code → description */
    private static function wmoDescription(int $code): string
    {
        return match (true) {
            $code === 0                       => 'Clear sky',
            $code <= 3                        => 'Partly cloudy',
            $code <= 48                       => 'Foggy',
            $code <= 57                       => 'Drizzle',
            $code <= 67                       => 'Rain',
            $code <= 77                       => 'Snow',
            $code <= 82                       => 'Rain showers',
            $code <= 86                       => 'Snow showers',
            $code <= 99                       => 'Thunderstorm',
            default                           => 'Variable',
        };
    }

    /** WMO weather code → OpenWeather-style icon key for UI emoji mapping */
    private static function wmoIcon(int $code): string
    {
        return match (true) {
            $code === 0                       => '01d',
            $code <= 2                        => '02d',
            $code === 3                       => '03d',
            $code <= 48                       => '50d',
            $code <= 57                       => '09d',
            $code <= 67                       => '10d',
            $code <= 82                       => '09d',
            $code <= 99                       => '11d',
            default                           => '02d',
        };
    }

    /**
     * Health check label for weather provider.
     */
    public static function getWeatherStatus(): string
    {
        return !empty(WEATHER_API_KEY) ? 'openweathermap' : 'open-meteo';
    }

    /**
     * Offline fallback only when live APIs are unreachable.
     */
    private static function getMockWeather(float $lat, float $lon): array
    {
        $hour = (int) date('G');
        $temp = $hour < 12 ? 28 : ($hour < 17 ? 32 : 26);

        $data = [
            'temperature' => $temp,
            'feels_like'  => $temp + 2,
            'humidity'    => 72,
            'wind_speed'  => 3.5,
            'conditions'  => 'Partly cloudy',
            'icon'        => '02d',
            'rain_chance' => 35,
            'forecast'    => [
                ['time' => 'Today', 'temperature' => $temp, 'rain_chance' => 35, 'conditions' => 'Partly cloudy', 'icon' => '02d'],
                ['time' => 'Tonight', 'temperature' => 24, 'rain_chance' => 20, 'conditions' => 'Clear', 'icon' => '01n'],
                ['time' => 'Tomorrow', 'temperature' => 30, 'rain_chance' => 60, 'conditions' => 'Light rain', 'icon' => '10d'],
            ],
            'mock'     => true,
            'provider' => 'offline',
        ];

        $data['farming_advice'] = self::generateFarmingAdvice($data);
        $data['advice_tips'] = self::generateAdviceTips($data);
        return $data;
    }
}
