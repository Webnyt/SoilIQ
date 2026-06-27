<?php
/**
 * SOILIQ — Translation Service
 * Loads UI translations from JSON language files.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

class Translate
{
    private static array $cache = [];

    /**
     * Load translations for a given language code.
     */
    public static function load(string $lang = DEFAULT_LANGUAGE): array
    {
        if (isset(self::$cache[$lang])) {
            return self::$cache[$lang];
        }

        if (!in_array($lang, SUPPORTED_LANGUAGES, true)) {
            $lang = DEFAULT_LANGUAGE;
        }

        $path = SOILIQ_ROOT . "/api/lang/{$lang}.json";
        if (!file_exists($path)) {
            $path = SOILIQ_ROOT . '/api/lang/en.json';
        }

        $data = json_decode(file_get_contents($path), true) ?: [];
        self::$cache[$lang] = $data;
        return $data;
    }

    /**
     * Get a single translation key with optional fallback.
     */
    public static function get(string $key, string $lang = DEFAULT_LANGUAGE): string
    {
        $translations = self::load($lang);
        $keys = explode('.', $key);
        $value = $translations;

        foreach ($keys as $k) {
            if (!is_array($value) || !isset($value[$k])) {
                return $key;
            }
            $value = $value[$k];
        }

        return is_string($value) ? $value : $key;
    }
}
