<?php
/**
 * SOILIQ — Chat Service
 * AI agronomist conversations via Claude API with mock fallback.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/claude.php';
require_once __DIR__ . '/snwolley.php';
require_once __DIR__ . '/database.php';

class ChatService
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
You are an experienced agronomist helping smallholder farmers in Ghana. Your advice must be practical, simple, affordable, localized, and prioritize sustainable farming.

Guidelines:
- Use short paragraphs and bullet points when helpful
- Recommend locally available inputs (NPK, urea, neem oil, compost, etc.)
- Reference Ghana's seasons (major rainy: Mar-Jul, minor rainy: Sep-Nov, dry: Dec-Feb)
- Mention costs in Ghana Cedis (GHS) when relevant
- Never recommend dangerous chemical misuse — always mention safety
- If unsure, say so and suggest consulting local extension officer
PROMPT;

    private const MAX_HISTORY = 20;

    /**
     * Send a user message and get agronomist response.
     */
    public static function sendMessage(string $message, string $language = 'en', array $history = [], ?array $farmerContext = null, ?int $userId = null): array
    {
        $message = trim($message);
        if ($message === '') {
            return ['success' => false, 'error' => 'Message cannot be empty'];
        }

        if (!empty(SNWOLLEY_AGENT_API_KEY)) {
            if ($userId === null) {
                return ['success' => false, 'error' => 'Login required'];
            }
            return self::snwolleyResponse($message, $language, $farmerContext, $userId);
        }

        if (empty(CLAUDE_API_KEY)) {
            return self::mockResponse($message, $language, $farmerContext);
        }

        $messages = self::buildMessages($history, $message);
        $systemPrompt = self::buildSystemPrompt($farmerContext);

        $result = Claude::chat($systemPrompt, $messages, $language);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success'  => true,
            'reply'    => $result['text'],
            'usage'    => $result['usage'] ?? [],
            'mock'     => false,
            'provider' => 'claude',
        ];
    }

    /**
     * Reset Snwolley conversation thread (new chat_id on next message).
     */
    public static function resetConversation(?int $userId = null): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if ($userId !== null) {
            unset($_SESSION[self::snwolleySessionKey($userId)]);
        }
        unset($_SESSION['snwolley_chat_id']);
    }

    /**
     * Delete stored chat messages for a user.
     */
    public static function clearHistory(int $userId): void
    {
        try {
            Database::query('DELETE FROM chat_messages WHERE user_id = :uid', ['uid' => $userId]);
        } catch (Exception $e) {
            // Silent fail if DB unavailable
        }
        self::resetConversation($userId);
    }

    private static function snwolleySessionKey(int $userId): string
    {
        return 'snwolley_chat_id_' . $userId;
    }

    /**
     * Send message via Snwolley Agents API.
     */
    private static function snwolleyResponse(string $message, string $language, ?array $context, int $userId): array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $sessionKey = self::snwolleySessionKey($userId);
        $chatId = isset($_SESSION[$sessionKey])
            ? (string) $_SESSION[$sessionKey]
            : null;
        $langNote = self::languageNote($language);
        $agentMessage = $chatId === null
            ? self::buildSystemPrompt($context) . "\n\n{$langNote}\n\nFarmer question: {$message}"
            : "{$langNote}\n\n{$message}";

        $result = Snwolley::chat($agentMessage, $chatId);

        if (!$result['success']) {
            if (!empty(CLAUDE_API_KEY)) {
                $messages = self::buildMessages([], $message);
                $fallback = Claude::chat(self::buildSystemPrompt($context), $messages, $language);
                if ($fallback['success']) {
                    return [
                        'success'  => true,
                        'reply'    => $fallback['text'],
                        'mock'     => false,
                        'provider' => 'claude',
                    ];
                }
            }
            return [
                'success' => false,
                'error'   => $result['error'] ?? 'Snwolley unavailable',
            ];
        }

        if (!empty($result['chat_id'])) {
            $_SESSION[$sessionKey] = (string) $result['chat_id'];
        }

        return [
            'success'  => true,
            'reply'    => $result['content'],
            'mock'     => false,
            'provider' => 'snwolley',
            'chat_id'  => $result['chat_id'] ?? null,
        ];
    }

    /**
     * Language instruction for Snwolley agent messages.
     */
    private static function languageNote(string $language): string
    {
        return match ($language) {
            'twi'     => 'Respond in Twi (Akan). Use simple, clear language for farmers.',
            'dagbani' => 'Respond in Dagbani. Use simple, clear language for farmers.',
            default   => 'Respond in English. Use simple, clear language for farmers.',
        };
    }

    /**
     * Save chat exchange to database.
     */
    public static function saveMessages(string $userMessage, string $assistantReply, string $language = 'en', ?int $userId = null): void
    {
        if ($userId === null) {
            return;
        }

        try {
            $uid = $userId;
            Database::query(
                'INSERT INTO chat_messages (user_id, role, content, language) VALUES (:uid, :role, :content, :lang)',
                ['uid' => $uid, 'role' => 'user', 'content' => $userMessage, 'lang' => $language]
            );
            Database::query(
                'INSERT INTO chat_messages (user_id, role, content, language) VALUES (:uid, :role, :content, :lang)',
                ['uid' => $uid, 'role' => 'assistant', 'content' => $assistantReply, 'lang' => $language]
            );
        } catch (Exception $e) {
            // Silent fail if DB unavailable
        }
    }

    /**
     * Load recent chat history from database.
     */
    public static function loadHistory(?int $userId = null, int $limit = 50): array
    {
        if ($userId === null) {
            return [];
        }

        try {
            $rows = Database::fetchAll(
                'SELECT role, content, language, created_at FROM chat_messages
                 WHERE user_id = :uid ORDER BY created_at ASC LIMIT :limit',
                ['uid' => $userId, 'limit' => $limit]
            );
            return array_map(fn($r) => [
                'role'      => $r['role'],
                'content'   => $r['content'],
                'language'  => $r['language'],
                'timestamp' => strtotime($r['created_at']) * 1000,
            ], $rows);
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Build Claude messages array from history + new message.
     */
    private static function buildMessages(array $history, string $newMessage): array
    {
        $messages = [];
        $recent = array_slice($history, -self::MAX_HISTORY);

        foreach ($recent as $entry) {
            if (!isset($entry['role'], $entry['content'])) continue;
            if (!in_array($entry['role'], ['user', 'assistant'], true)) continue;
            $messages[] = ['role' => $entry['role'], 'content' => $entry['content']];
        }

        $messages[] = ['role' => 'user', 'content' => $newMessage];
        return $messages;
    }

    /**
     * Enrich system prompt with farmer context.
     */
    private static function buildSystemPrompt(?array $context): string
    {
        $prompt = self::SYSTEM_PROMPT;

        if ($context) {
            $parts = [];
            if (!empty($context['name'])) $parts[] = "Farmer name: {$context['name']}";
            if (!empty($context['region'])) $parts[] = "Region: {$context['region']}";
            if (!empty($context['district'])) $parts[] = "District: {$context['district']}";
            if (!empty($context['farm_size'])) $parts[] = "Farm size: {$context['farm_size']} acres";
            if (!empty($context['primary_crops'])) {
                $crops = is_array($context['primary_crops']) ? implode(', ', $context['primary_crops']) : $context['primary_crops'];
                $parts[] = "Primary crops: {$crops}";
            }
            if ($parts) {
                $prompt .= "\n\nFarmer context:\n" . implode("\n", $parts);
            }
        }

        return $prompt;
    }

    /**
     * Keyword-based mock responses for development without API key.
     */
    private static function mockResponse(string $message, string $language, ?array $context): array
    {
        $lower = strtolower($message);
        $region = $context['region'] ?? 'Ashanti';
        $crops = is_array($context['primary_crops'] ?? null)
            ? implode(', ', $context['primary_crops'])
            : ($context['primary_crops'] ?? 'maize');

        if (str_contains($lower, 'plant') || str_contains($lower, 'season') || str_contains($lower, 'sug')) {
            $reply = "**Planting advice for {$region}:**\n\n"
                . "Based on your crops ({$crops}), here's what I recommend:\n\n"
                . "- **Maize**: Plant at the start of rains (March–April or August–September)\n"
                . "- **Cassava**: Plant cuttings March–June for best yields\n"
                . "- **Tomato**: Start nursery 4 weeks before transplanting\n\n"
                . "Use certified seeds and apply NPK 15-15-15 (2 bags/acre, ~GHS 360) at planting.";
        } elseif (str_contains($lower, 'soil') || str_contains($lower, 'asase') || str_contains($lower, 'tihi')) {
            $reply = "**Soil improvement tips:**\n\n"
                . "1. Add **compost or farmyard manure** (5 tons/acre) before planting\n"
                . "2. Plant **cowpea** as cover crop to fix nitrogen\n"
                . "3. Apply mulch to retain moisture during dry spells\n"
                . "4. Test soil with SOILIQ's Analyze Soil feature for precise NPK advice\n\n"
                . "Organic matter is the cheapest way to improve Ghana's sandy loam soils.";
        } elseif (str_contains($lower, 'fertilizer') || str_contains($lower, 'npk') || str_contains($lower, 'urea')) {
            $reply = "**Fertilizer guide for {$crops}:**\n\n"
                . "- **At planting**: NPK 15-15-15 — 2 bags/acre (~GHS 360)\n"
                . "- **4 weeks after**: Urea 46% N — 1 bag/acre (~GHS 120)\n"
                . "- **Organic option**: Poultry manure — 10 bags/acre (often free on-farm)\n\n"
                . "Apply when soil is moist. Avoid fertilizing before heavy rain.";
        } elseif (str_contains($lower, 'armyworm') || str_contains($lower, 'pest') || str_contains($lower, 'worm')) {
            $reply = "**Fall armyworm control:**\n\n"
                . "1. **Scout** fields twice weekly — check leaf whorls for frass\n"
                . "2. **Organic**: Neem oil spray (30ml/L water) or Bt (Bacillus thuringiensis)\n"
                . "3. **Chemical**: Emamectin benzoate — follow label rates carefully\n"
                . "4. Install **pheromone traps** at 4 per acre for early warning\n\n"
                . "Check SOILIQ Pest Alerts for current risk in {$region}.";
        } elseif (str_contains($lower, 'water') || str_contains($lower, 'rain') || str_contains($lower, 'osu')) {
            $reply = "**Water management tips:**\n\n"
                . "- Water early morning (5–7 AM) or evening to reduce evaporation\n"
                . "- Use mulch around tomato and pepper to conserve moisture\n"
                . "- During dry season, prioritize high-value crops\n"
                . "- Check SOILIQ Weather for rain forecasts before field work";
        } elseif (str_contains($lower, 'tomato') || str_contains($lower, 'maize') || str_contains($lower, 'cassava')) {
            $reply = "For **{$crops}** in {$region}, focus on:\n\n"
                . "- Timely planting aligned with rains\n"
                . "- Regular scouting for pests and diseases\n"
                . "- Balanced fertilization (don't skip phosphorus at planting)\n"
                . "- Use SOILIQ Plant Doctor if you see leaf damage\n\n"
                . "Ask me about a specific problem and I'll give detailed advice!";
        } else {
            $name = $context['name'] ?? 'Farmer';
            $reply = "Hello {$name}! I'm your SOILIQ agronomist. 🌾\n\n"
                . "I can help with:\n"
                . "- **What to plant** this season\n"
                . "- **Soil improvement** and fertilizer\n"
                . "- **Pest and disease** control\n"
                . "- **Water and weather** planning\n\n"
                . "What would you like to know about your farm in {$region}?";
        }

        return [
            'success' => true,
            'reply'   => $reply,
            'mock'    => true,
        ];
    }
}
