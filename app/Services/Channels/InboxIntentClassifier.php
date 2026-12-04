<?php

namespace App\Services\Channels;

use App\Enums\InboxIntent;
use App\Services\Admin\GeminiClient;
use App\Services\Channels\Text\BanglishNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * LLM fallback intent classifier for messy Bangla, Banglish, English, and typo-heavy
 * customer messages that local deterministic/fuzzy rules could not classify confidently.
 */
class InboxIntentClassifier
{
    public const AUTO_REPLY_MIN_CONFIDENCE = 0.80;

    public const SUGGEST_MIN_CONFIDENCE = 0.55;

    /** @var list<string> */
    public const ALLOWED_INTENTS = [
        InboxIntent::Price->value,
        InboxIntent::Negotiate->value,
        InboxIntent::Delivery->value,
        InboxIntent::Order->value,
        InboxIntent::ColorGuarantee->value,
        InboxIntent::Greeting->value,
        'location',
        'advance',
    ];

    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly BanglishNormalizer $normalizer,
    ) {}

    /**
     * Classify a customer message with optional recent context lines.
     *
     * @param  list<string>  $recentContext
     * @return array{intent: ?string, confidence: float, secondary_intent: ?string, reason: string}
     */
    public function classify(string $message, array $recentContext = []): array
    {
        $normalized = $this->normalizer->normalize($message);
        if ($normalized === '' || ! $this->gemini->isConfigured()) {
            return $this->emptyResult('unconfigured_or_empty');
        }

        $contextLines = array_values(array_filter(array_map(
            static fn (string $line): string => trim($line),
            array_slice($recentContext, -3),
        )));

        $cacheKey = 'inbox:intent-classifier:v1:'.sha1($normalized.'|'.implode("\n", $contextLines));

        $compute = function () use ($message, $contextLines): array {
            try {
                $response = $this->gemini->generateJson(
                    $this->systemPrompt(),
                    $this->userPrompt($message, $contextLines),
                    ['temperature' => 0.1],
                );

                return $this->sanitize($response);
            } catch (Throwable $e) {
                Log::warning('InboxIntentClassifier failed.', [
                    'error' => $e->getMessage(),
                ]);

                return $this->emptyResult('error');
            }
        };

        if (app()->runningUnitTests()) {
            return $compute();
        }

        return Cache::remember($cacheKey, now()->addHours(24), $compute);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{intent: ?string, confidence: float, secondary_intent: ?string, reason: string}
     */
    private function sanitize(array $raw): array
    {
        $intent = strtolower(trim((string) ($raw['intent'] ?? '')));
        if (! in_array($intent, self::ALLOWED_INTENTS, true)) {
            $intent = null;
        }

        $secondary = strtolower(trim((string) ($raw['secondary_intent'] ?? '')));
        if (! in_array($secondary, self::ALLOWED_INTENTS, true) || $secondary === $intent) {
            $secondary = null;
        }

        $confidence = (float) ($raw['confidence'] ?? 0.0);
        $confidence = max(0.0, min(1.0, $confidence));

        return [
            'intent' => $intent,
            'confidence' => $confidence,
            'secondary_intent' => $secondary,
            'reason' => trim((string) ($raw['reason'] ?? '')),
        ];
    }

    /**
     * @return array{intent: ?string, confidence: float, secondary_intent: ?string, reason: string}
     */
    private function emptyResult(string $reason): array
    {
        return [
            'intent' => null,
            'confidence' => 0.0,
            'secondary_intent' => null,
            'reason' => $reason,
        ];
    }

    private function systemPrompt(): string
    {
        $intents = implode(', ', self::ALLOWED_INTENTS);

        return <<<PROMPT
You classify customer inbox messages for Sundoritoma (a Bangladeshi online jewelry/fashion store).
Customers write in Bangla, Banglish (romanized Bengali), English, or a mix with heavy typos and slang.

Classify the customer's PRIMARY intent into one of:
- price: asking the price/cost/rate of a product ("eta koto?", "dam koto", "price pls")
- negotiate: bargaining, asking for discount, fixed price check ("kom hobe?", "discount diben?", "last price")
- delivery: asking about delivery charge, delivery time, courier, or when it arrives ("delivery charge koto?", "kobe pabo?")
- order: asking how to order or saying they want to place an order ("kivabe order korbo?", "order korte chai")
- color_guarantee: asking if color fades, rusts, turns black, or has a color guarantee ("color jabe naki?", "kalo hobe?")
- location: asking about shop/showroom address or pickup location ("shop kothay?", "showroom ache?")
- advance: asking about advance payment, cash on delivery, or bKash/Nagad ("advance korte hobe?", "cod ache?")
- greeting: simple greeting only ("hi", "hello", "assalamu alaikum", "apu")
- other: anything else (order status, complaint, address details, unclear)

Allowed intent values: {$intents}, other.

Return ONLY valid JSON with keys:
{"intent": string, "confidence": number (0 to 1), "secondary_intent": string|null, "reason": short string}
PROMPT;
    }

    /**
     * @param  list<string>  $contextLines
     */
    private function userPrompt(string $message, array $contextLines): string
    {
        $prompt = '';
        if ($contextLines !== []) {
            $prompt .= "Recent conversation context:\n- ".implode("\n- ", $contextLines)."\n\n";
        }

        return $prompt."Customer message:\n".$message;
    }
}
