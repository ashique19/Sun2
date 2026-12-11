<?php

namespace App\Services\Channels;

use App\Enums\InboxIntent;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Services\Admin\GeminiClient;
use App\Services\Channels\Text\BanglishNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Context-aware LLM intent classifier for messy Bangla, Banglish, English, and typo-heavy
 * customer messages. Classifies into strict known intents so the app only sends
 * pre-approved templates & real DB data (zero hallucination risk).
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
        'delivery_receipt',
        'thanks',
        'video_request',
        'existing_order_tracking',
    ];

    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly BanglishNormalizer $normalizer,
    ) {}

    /**
     * Classify a customer message with recent conversation context and active-order state.
     *
     * @return array{intent: ?string, confidence: float, secondary_intent: ?string, reason: string}
     */
    public function classifyForConversation(ChannelConversation $conversation, ChannelMessage $message): array
    {
        $text = trim((string) ($message->body ?? ''));
        if ($text === '') {
            return $this->emptyResult('empty');
        }

        $recent = ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('id', '<', $message->id)
            ->whereNotNull('body')
            ->orderByDesc('id')
            ->limit(4)
            ->get(['direction', 'body'])
            ->reverse()
            ->map(function (ChannelMessage $row): string {
                $speaker = $row->direction === ChannelMessage::DIRECTION_OUTBOUND ? 'Agent' : 'Customer';

                return $speaker.': '.mb_strimwidth(trim((string) $row->body), 0, 140, '…');
            })
            ->values()
            ->all();

        $activeOrder = app(ChannelOrderDraftCatcher::class)->blockedSummary($conversation);
        $activeOrderContext = $activeOrder !== null
            ? sprintf(
                'Order #%s (%s)',
                (string) ($activeOrder['order_number'] ?? ''),
                (string) ($activeOrder['label'] ?? 'Active'),
            )
            : null;

        return $this->classify($text, $recent, $activeOrderContext);
    }

    /**
     * Classify a customer message with optional recent context lines and active order info.
     *
     * @param  list<string>  $recentContext
     * @return array{intent: ?string, confidence: float, secondary_intent: ?string, reason: string}
     */
    public function classify(string $message, array $recentContext = [], ?string $activeOrderContext = null): array
    {
        $normalized = $this->normalizer->normalize($message);
        if ($normalized === '' || ! $this->gemini->isConfigured()) {
            return $this->emptyResult('unconfigured_or_empty');
        }

        $contextLines = array_values(array_filter(array_map(
            static fn (string $line): string => trim($line),
            array_slice($recentContext, -4),
        )));

        $orderNote = trim((string) ($activeOrderContext ?? ''));
        $cacheKey = 'inbox:intent-classifier:v2:'.sha1($normalized.'|'.$orderNote.'|'.implode("\n", $contextLines));

        $compute = function () use ($message, $contextLines, $orderNote): array {
            try {
                $response = $this->gemini->generateJson(
                    $this->systemPrompt(),
                    $this->userPrompt($message, $contextLines, $orderNote),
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
- price: asking the price/cost/rate of a product ("eta koto?", "dam koto", "pp", "price pls")
- negotiate: bargaining, asking for discount, fixed price check ("kom hobe?", "discount diben?", "last price")
- delivery: pre-order question about delivery charge or normal delivery time ("delivery charge koto?", "kobe pabo?" when NO active order exists)
- existing_order_tracking: customer ALREADY has an active/dispatched order and is asking when their parcel will arrive or about its status ("parsel kobe pabo", "order confirm korechi")
- order: asking how to order or expressing buy intent ("kivabe order korbo?", "nite chai", "order korte chai") — NOT declines like "nibo na" / "nite chai na"
- color_guarantee: asking if color fades, rusts, turns black, or has a color guarantee ("color jabe naki?", "kalo hobe na?", "কালো হবেনা এগুলো")
- location: asking about shop/showroom address or pickup location ("shop kothay?", "showroom ache?")
- advance: asking about advance payment, cash on delivery, or bKash/Nagad ("advance korte hobe?", "cod ache?")
- delivery_receipt: confirming they received the parcel or praising the received product ("ডেলিভারি পেয়েছি", "parcel paichi", "প্রোডাক্ট ভালো আসছে")
- video_request: asking for a real video or reel of a product ("real video ache?", "ভিডিও দেখান")
- thanks: standalone courtesy thank-you only ("thank you", "thanks apu", "ধন্যবাদ"). IMPORTANT: Banglish "ty" means "তাই" (so/therefore), NOT "thank you"!
- greeting: simple greeting only ("hi", "hello", "assalamu alaikum", "apu")
- other: anything else needing a human agent (urgent specific date request like "13 tarikhe dite parben?", complaint, exchange, address details, unclear)

Allowed intent values: {$intents}, other.

Return ONLY valid JSON with keys:
{"intent": string, "confidence": number (0 to 1), "secondary_intent": string|null, "reason": short string}
PROMPT;
    }

    /**
     * @param  list<string>  $contextLines
     */
    private function userPrompt(string $message, array $contextLines, string $orderNote = ''): string
    {
        $prompt = '';
        if ($orderNote !== '') {
            $prompt .= "Customer active order: {$orderNote}\n\n";
        }

        if ($contextLines !== []) {
            $prompt .= "Recent conversation context:\n- ".implode("\n- ", $contextLines)."\n\n";
        }

        return $prompt."Customer message:\n".$message;
    }
}
