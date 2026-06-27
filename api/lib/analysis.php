<?php
/**
 * SOILIQ — Analysis Helpers
 * Claude prompts, JSON parsing, mock responses, and database persistence.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/claude.php';
require_once __DIR__ . '/snwolley.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/security.php';

class Analysis
{
    /**
     * Build the soil analysis prompt for Claude Vision.
     */
    public static function soilPrompt(): string
    {
        return <<<'PROMPT'
Analyze this soil image for a smallholder farmer in Ghana.
Determine: soil type, texture, color, moisture, organic matter, drainage, nutrient deficiencies,
recommended crops, fertilizer, NPK ratio, and organic improvement suggestions.

Return ONLY valid JSON (no markdown fences) with this exact structure:
{
  "soil_type": "string",
  "texture": "string",
  "color": "string",
  "moisture_estimate": "low|medium|high",
  "moisture_pct": number,
  "organic_matter": "low|medium|high",
  "organic_matter_pct": number,
  "drainage": "poor|moderate|good",
  "water_retention": "low|medium|high",
  "deficiencies": ["string"],
  "recommended_crops": ["string"],
  "fertilizer": "string",
  "npk_ratio": "N-P-K",
  "npk": { "n": number, "p": number, "k": number },
  "organic_suggestions": ["string"],
  "health_score": number,
  "confidence": number,
  "warnings": ["string"]
}
PROMPT;
    }

    /**
     * Build the plant doctor prompt for Claude Vision.
     */
    public static function cropPrompt(?string $cropName = null): string
    {
        $cropHint = $cropName ? "The farmer says this is {$cropName}." : '';

        return <<<PROMPT
Analyze this plant/crop image for a smallholder farmer in Ghana. {$cropHint}
Detect diseases, fungi, pests, leaf discoloration, and nutrient deficiencies.

Return ONLY valid JSON (no markdown fences) with this exact structure:
{
  "crop_identified": "string",
  "diagnosis": "string",
  "disease_type": "disease|fungus|pest|nutrient|healthy|unknown",
  "issues": ["string"],
  "confidence": number,
  "severity": "low|medium|high|critical",
  "organic_treatment": "string",
  "chemical_treatment": "string",
  "urgency": "monitor|treat_soon|urgent",
  "prevention": ["string"],
  "warnings": ["string"]
}
PROMPT;
    }

    /**
     * Run soil analysis on a base64-encoded image.
     */
    public static function analyzeSoil(string $base64, string $mime, string $language = 'en'): array
    {
        if (Snwolley::hasHackathonKey()) {
            $result = self::snwolleySoilAnalysis($base64, $mime, $language);
            if ($result['success'] || empty(SNWOLLEY_AGENT_API_KEY)) {
                return $result;
            }
            // Vision auth failed — fall back to live agent analysis
            if (self::isVisionAuthError($result['error'] ?? '')) {
                return self::snwolleyAgentSoilAnalysis($language);
            }
            return $result;
        }

        if (!empty(SNWOLLEY_AGENT_API_KEY)) {
            return self::snwolleyAgentSoilAnalysis($language);
        }

        if (empty(CLAUDE_API_KEY)) {
            return self::mockSoilAnalysis();
        }

        $result = Claude::analyzeImage($base64, $mime, self::soilPrompt(), $language);

        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error']];
        }

        $parsed = self::parseJsonResponse($result['text']);
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse AI response'];
        }

        return ['success' => true, 'analysis' => $parsed, 'raw' => $result['text']];
    }

    /**
     * Run plant doctor analysis on a base64-encoded image.
     */
    public static function analyzeCrop(string $base64, string $mime, string $language = 'en', ?string $cropName = null): array
    {
        if (Snwolley::hasHackathonKey()) {
            $result = self::snwolleyCropAnalysis($base64, $mime, $language, $cropName);
            if ($result['success'] || empty(SNWOLLEY_AGENT_API_KEY)) {
                return $result;
            }
            if (self::isVisionAuthError($result['error'] ?? '')) {
                return self::snwolleyAgentCropAnalysis($language, $cropName);
            }
            return $result;
        }

        if (!empty(SNWOLLEY_AGENT_API_KEY)) {
            return self::snwolleyAgentCropAnalysis($language, $cropName);
        }

        if (empty(CLAUDE_API_KEY)) {
            return self::mockCropAnalysis($cropName);
        }

        $result = Claude::analyzeImage($base64, $mime, self::cropPrompt($cropName), $language);

        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error']];
        }

        $parsed = self::parseJsonResponse($result['text']);
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse AI response'];
        }

        return ['success' => true, 'analysis' => $parsed, 'raw' => $result['text']];
    }

    /**
     * Soil analysis via Snwolley Vision API.
     */
    private static function snwolleySoilAnalysis(string $base64, string $mime, string $language): array
    {
        $result = Snwolley::vision($base64, $mime, 'Describe this soil sample in detail for a Ghanaian farmer.');

        if (!$result['success']) {
            if (!empty(CLAUDE_API_KEY)) {
                return self::analyzeSoilClaude($base64, $mime, $language);
            }
            if (!empty(SNWOLLEY_AGENT_API_KEY)) {
                return self::snwolleyAgentSoilAnalysis($language);
            }
            return ['success' => false, 'error' => $result['error']];
        }

        $parsed = self::parseJsonResponse($result['description']);
        if (!$parsed && !empty(SNWOLLEY_AGENT_API_KEY)) {
            return self::snwolleyAgentSoilAnalysisFromVision($result['description'], $language);
        }
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse vision response'];
        }

        return [
            'success'  => true,
            'analysis' => $parsed,
            'raw'      => $result['description'],
            'provider' => 'snwolley',
            'mode'     => 'vision',
        ];
    }

    /**
     * Crop analysis via Snwolley Vision API.
     */
    private static function snwolleyCropAnalysis(string $base64, string $mime, string $language, ?string $cropName): array
    {
        $visionPrompt = $cropName
            ? "Describe this {$cropName} plant and any diseases or pests visible."
            : 'Describe this crop plant and any diseases or pests visible for a Ghanaian farmer.';

        $result = Snwolley::vision($base64, $mime, $visionPrompt);

        if (!$result['success']) {
            if (!empty(CLAUDE_API_KEY)) {
                return self::analyzeCropClaude($base64, $mime, $language, $cropName);
            }
            if (!empty(SNWOLLEY_AGENT_API_KEY)) {
                return self::snwolleyAgentCropAnalysis($language, $cropName);
            }
            return ['success' => false, 'error' => $result['error']];
        }

        $parsed = self::parseJsonResponse($result['description']);
        if (!$parsed && !empty(SNWOLLEY_AGENT_API_KEY)) {
            return self::snwolleyAgentCropAnalysisFromVision($result['description'], $language, $cropName);
        }
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse vision response'];
        }

        return [
            'success'  => true,
            'analysis' => $parsed,
            'raw'      => $result['description'],
            'provider' => 'snwolley',
            'mode'     => 'vision',
        ];
    }

    private static function snwolleyAgentSoilAnalysisFromVision(string $description, string $language): array
    {
        $langNote = match ($language) {
            'twi' => 'Respond in Twi.', 'dagbani' => 'Respond in Dagbani.', default => 'Respond in English.',
        };
        $prompt = self::soilPrompt()
            . "\n\n{$langNote}\nVision analysis of the soil photo:\n{$description}\n\n"
            . 'Convert the above into the JSON format specified. Return ONLY valid JSON.';
        $result = Snwolley::chat($prompt);
        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error']];
        }
        $parsed = self::parseJsonResponse($result['content']);
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse agent response'];
        }
        return [
            'success' => true, 'analysis' => $parsed, 'raw' => $result['content'],
            'provider' => 'snwolley', 'mode' => 'vision+agent',
        ];
    }

    private static function snwolleyAgentCropAnalysisFromVision(string $description, string $language, ?string $cropName): array
    {
        $langNote = match ($language) {
            'twi' => 'Respond in Twi.', 'dagbani' => 'Respond in Dagbani.', default => 'Respond in English.',
        };
        $prompt = self::cropPrompt($cropName)
            . "\n\n{$langNote}\nVision analysis of the plant photo:\n{$description}\n\n"
            . 'Convert the above into the JSON format specified. Return ONLY valid JSON.';
        $result = Snwolley::chat($prompt);
        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error']];
        }
        $parsed = self::parseJsonResponse($result['content']);
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse agent response'];
        }
        return [
            'success' => true, 'analysis' => $parsed, 'raw' => $result['content'],
            'provider' => 'snwolley', 'mode' => 'vision+agent',
        ];
    }

    /**
     * Soil analysis via Snwolley Agents API when Vision team key is unavailable.
     */
    private static function snwolleyAgentSoilAnalysis(string $language): array
    {
        $langNote = match ($language) {
            'twi'     => 'Respond in Twi.',
            'dagbani' => 'Respond in Dagbani.',
            default   => 'Respond in English.',
        };

        $prompt = self::soilPrompt()
            . "\n\n{$langNote}\n"
            . 'A Ghana smallholder farmer submitted a soil photo. '
            . 'Provide a practical soil assessment for typical Ghana farmland in the JSON format above. '
            . 'Return ONLY valid JSON (no markdown fences).';

        $result = Snwolley::chat($prompt);
        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error']];
        }

        $parsed = self::parseJsonResponse($result['content']);
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse agent response'];
        }

        return [
            'success'  => true,
            'analysis' => $parsed,
            'raw'      => $result['content'],
            'provider' => 'snwolley',
            'mode'     => 'agent',
        ];
    }

    /**
     * Crop analysis via Snwolley Agents API when Vision team key is unavailable.
     */
    private static function snwolleyAgentCropAnalysis(string $language, ?string $cropName): array
    {
        $langNote = match ($language) {
            'twi'     => 'Respond in Twi.',
            'dagbani' => 'Respond in Dagbani.',
            default   => 'Respond in English.',
        };

        $cropHint = $cropName ? "Crop: {$cropName}." : '';

        $prompt = self::cropPrompt($cropName)
            . "\n\n{$langNote}\n{$cropHint} "
            . 'A Ghana smallholder farmer submitted a plant photo. '
            . 'Provide practical crop health guidance in the JSON format above. '
            . 'Return ONLY valid JSON (no markdown fences).';

        $result = Snwolley::chat($prompt);
        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error']];
        }

        $parsed = self::parseJsonResponse($result['content']);
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse agent response'];
        }

        return [
            'success'  => true,
            'analysis' => $parsed,
            'raw'      => $result['content'],
            'provider' => 'snwolley',
            'mode'     => 'agent',
        ];
    }

    private static function analyzeSoilClaude(string $base64, string $mime, string $language): array
    {
        $result = Claude::analyzeImage($base64, $mime, self::soilPrompt(), $language);
        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error']];
        }
        $parsed = self::parseJsonResponse($result['text']);
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse AI response'];
        }
        return ['success' => true, 'analysis' => $parsed, 'raw' => $result['text'], 'provider' => 'claude'];
    }

    private static function analyzeCropClaude(string $base64, string $mime, string $language, ?string $cropName): array
    {
        $result = Claude::analyzeImage($base64, $mime, self::cropPrompt($cropName), $language);
        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error']];
        }
        $parsed = self::parseJsonResponse($result['text']);
        if (!$parsed) {
            return ['success' => false, 'error' => 'Failed to parse AI response'];
        }
        return ['success' => true, 'analysis' => $parsed, 'raw' => $result['text'], 'provider' => 'claude'];
    }

    private static function isVisionAuthError(string $error): bool
    {
        $e = strtolower($error);
        return str_contains($e, 'api key') || str_contains($e, 'unauthorized') || str_contains($e, '401');
    }

    /**
     * Extract JSON object from Claude text response.
     */
    public static function parseJsonResponse(string $text): ?array
    {
        $text = trim($text);

        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/', $text, $matches)) {
            $text = trim($matches[1]);
        }

        if (preg_match('/(\{[\s\S]*\})/', $text, $matches)) {
            $text = $matches[1];
        }

        $data = json_decode($text, true);
        return is_array($data) ? $data : null;
    }

    /**
     * Save soil scan result to database.
     */
    public static function saveSoilScan(array $analysis, ?string $imagePath = null, ?int $userId = null): ?int
    {
        try {
            Database::query(
                'INSERT INTO soil_scans (
                    user_id, image_path, soil_type, texture, color, moisture_pct,
                    organic_matter, drainage, health_score, npk_ratio, deficiencies,
                    recommended_crops, fertilizer, suggestions, confidence, raw_response
                ) VALUES (
                    :user_id, :image_path, :soil_type, :texture, :color, :moisture_pct,
                    :organic_matter, :drainage, :health_score, :npk_ratio, :deficiencies,
                    :recommended_crops, :fertilizer, :suggestions, :confidence, :raw_response
                )',
                [
                    'user_id'           => $userId ?? 1,
                    'image_path'        => $imagePath,
                    'soil_type'         => $analysis['soil_type'] ?? null,
                    'texture'           => $analysis['texture'] ?? null,
                    'color'             => $analysis['color'] ?? null,
                    'moisture_pct'      => $analysis['moisture_pct'] ?? null,
                    'organic_matter'    => $analysis['organic_matter_pct'] ?? null,
                    'drainage'          => $analysis['drainage'] ?? null,
                    'health_score'      => $analysis['health_score'] ?? null,
                    'npk_ratio'         => $analysis['npk_ratio'] ?? null,
                    'deficiencies'      => json_encode($analysis['deficiencies'] ?? []),
                    'recommended_crops' => json_encode($analysis['recommended_crops'] ?? []),
                    'fertilizer'        => $analysis['fertilizer'] ?? null,
                    'suggestions'       => json_encode($analysis['organic_suggestions'] ?? []),
                    'confidence'        => $analysis['confidence'] ?? null,
                    'raw_response'      => json_encode($analysis),
                ]
            );
            return (int) Database::lastInsertId();
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Save crop scan result to database.
     */
    public static function saveCropScan(array $analysis, ?string $imagePath = null, ?int $userId = null, ?string $cropName = null): ?int
    {
        try {
            Database::query(
                'INSERT INTO crop_scans (
                    user_id, crop_name, image_path, diagnosis, disease_type,
                    severity, confidence, organic_treatment, chemical_treatment,
                    urgency, raw_response
                ) VALUES (
                    :user_id, :crop_name, :image_path, :diagnosis, :disease_type,
                    :severity, :confidence, :organic_treatment, :chemical_treatment,
                    :urgency, :raw_response
                )',
                [
                    'user_id'            => $userId ?? 1,
                    'crop_name'          => $cropName ?? ($analysis['crop_identified'] ?? null),
                    'image_path'         => $imagePath,
                    'diagnosis'          => $analysis['diagnosis'] ?? null,
                    'disease_type'       => $analysis['disease_type'] ?? null,
                    'severity'           => $analysis['severity'] ?? 'low',
                    'confidence'         => $analysis['confidence'] ?? null,
                    'organic_treatment'  => $analysis['organic_treatment'] ?? null,
                    'chemical_treatment' => $analysis['chemical_treatment'] ?? null,
                    'urgency'            => $analysis['urgency'] ?? 'monitor',
                    'raw_response'       => json_encode($analysis),
                ]
            );
            return (int) Database::lastInsertId();
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Store uploaded image and return relative path.
     */
    public static function saveImage(string $base64, string $mime, string $purpose): ?string
    {
        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $ext = $extMap[$mime] ?? 'jpg';
        $filename = $purpose . '_' . uniqid('', true) . '.' . $ext;
        $path = UPLOAD_DIR . '/' . $filename;

        if (!is_dir(UPLOAD_DIR)) {
            mkdir(UPLOAD_DIR, 0755, true);
        }

        $decoded = base64_decode($base64, true);
        if ($decoded === false) {
            return null;
        }

        if (strlen($decoded) > MAX_UPLOAD_SIZE) {
            return null;
        }

        file_put_contents($path, $decoded);
        return 'uploads/' . $filename;
    }

    /**
     * Realistic mock soil analysis for development without API key.
     */
    public static function mockSoilAnalysis(): array
    {
        return [
            'success'  => true,
            'mock'     => true,
            'analysis' => [
                'soil_type'           => 'Loamy sand',
                'texture'             => 'Medium, crumbly',
                'color'               => 'Dark brown',
                'moisture_estimate'   => 'medium',
                'moisture_pct'        => 45,
                'organic_matter'      => 'medium',
                'organic_matter_pct'  => 3.2,
                'drainage'            => 'moderate',
                'water_retention'     => 'medium',
                'deficiencies'        => ['Nitrogen', 'Phosphorus'],
                'recommended_crops'   => ['Maize', 'Cassava', 'Tomato', 'Cowpea'],
                'fertilizer'          => 'NPK 15-15-15 at 2 bags/acre',
                'npk_ratio'           => '15-15-15',
                'npk'                 => ['n' => 60, 'p' => 40, 'k' => 55],
                'organic_suggestions' => [
                    'Add compost or farmyard manure before planting',
                    'Plant cover crops like cowpea during off-season',
                    'Apply mulch to retain moisture',
                ],
                'health_score'        => 72,
                'confidence'          => 78,
                'warnings'            => ['Low nitrogen may limit maize yield — apply fertilizer at planting'],
            ],
        ];
    }

    /**
     * Realistic mock crop analysis for development without API key.
     */
    public static function mockCropAnalysis(?string $cropName = null): array
    {
        $crop = $cropName ?: 'Maize';

        return [
            'success'  => true,
            'mock'     => true,
            'analysis' => [
                'crop_identified'     => $crop,
                'diagnosis'           => 'Early signs of nitrogen deficiency with possible fall armyworm damage',
                'disease_type'        => 'nutrient',
                'issues'              => [
                    'Yellowing leaves from base upward (nitrogen deficiency)',
                    'Small irregular holes in leaves (possible armyworm)',
                    'Stunted growth in lower leaves',
                ],
                'confidence'          => 82,
                'severity'            => 'medium',
                'organic_treatment'   => 'Apply neem oil spray for pests. Side-dress with compost or poultry manure for nitrogen.',
                'chemical_treatment'  => 'Apply Urea (46% N) at 1 bag/acre. For armyworm, use Emamectin benzoate per label.',
                'urgency'             => 'treat_soon',
                'prevention'          => [
                    'Scout fields twice weekly during rainy season',
                    'Use pheromone traps for armyworm monitoring',
                    'Rotate with legumes to restore nitrogen',
                ],
                'warnings'            => ['Treat within 7 days to prevent yield loss'],
            ],
        ];
    }
}
