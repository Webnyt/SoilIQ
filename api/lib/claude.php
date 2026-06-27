<?php
/**
 * SOILIQ — Claude API Client
 * Handles text and vision requests to Anthropic Claude API.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

class Claude
{
    private const API_URL = 'https://api.anthropic.com/v1/messages';

    /**
     * Send a text message to Claude and return the response.
     */
    public static function chat(string $systemPrompt, array $messages, string $language = 'en'): array
    {
        $langInstruction = self::getLanguageInstruction($language);
        $fullSystem = $systemPrompt . "\n\n" . $langInstruction;

        return self::request([
            'model'      => CLAUDE_MODEL,
            'max_tokens' => 2048,
            'system'     => $fullSystem,
            'messages'   => $messages,
        ]);
    }

    /**
     * Analyze an image using Claude Vision.
     */
    public static function analyzeImage(string $base64Image, string $mimeType, string $prompt, string $language = 'en'): array
    {
        $langInstruction = self::getLanguageInstruction($language);

        return self::request([
            'model'      => CLAUDE_MODEL,
            'max_tokens' => 2048,
            'system'     => $langInstruction,
            'messages'   => [[
                'role'    => 'user',
                'content' => [
                    [
                        'type'   => 'image',
                        'source' => [
                            'type'       => 'base64',
                            'media_type' => $mimeType,
                            'data'       => $base64Image,
                        ],
                    ],
                    [
                        'type' => 'text',
                        'text' => $prompt,
                    ],
                ],
            ]],
        ]);
    }

    /**
     * Execute HTTP request to Claude API.
     */
    private static function request(array $payload): array
    {
        if (empty(CLAUDE_API_KEY)) {
            return [
                'success' => false,
                'error'   => 'Claude API key not configured',
            ];
        }

        $ch = curl_init(self::API_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-api-key: ' . CLAUDE_API_KEY,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT    => 60,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['success' => false, 'error' => "API request failed: {$error}"];
        }

        $data = json_decode($response, true);

        if ($httpCode !== 200) {
            return [
                'success' => false,
                'error'   => $data['error']['message'] ?? 'Unknown API error',
            ];
        }

        $text = '';
        foreach ($data['content'] ?? [] as $block) {
            if ($block['type'] === 'text') {
                $text .= $block['text'];
            }
        }

        return [
            'success' => true,
            'text'    => $text,
            'usage'   => $data['usage'] ?? [],
            'raw'     => $data,
        ];
    }

    /**
     * Build language instruction for Claude responses.
     */
    private static function getLanguageInstruction(string $language): string
    {
        $map = [
            'en'     => 'Respond in English.',
            'twi'    => 'Respond in Twi (Akan). Use simple, clear language.',
            'dagbani' => 'Respond in Dagbani. Use simple, clear language.',
        ];

        return $map[$language] ?? $map['en'];
    }
}
