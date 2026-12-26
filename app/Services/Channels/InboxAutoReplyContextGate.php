<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Order;
use App\Models\Setting;
use App\Services\Admin\GeminiClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxAutoReplyContextGate
{
    public const HOLD_MESSAGE = 'জি, একটু সময় দিবেন প্লিজ, আমরা চেক করে জানাচ্ছি।';

    public const HOLD_COOLDOWN_MINUTES = 60;

    public const RAW_HOLD_FLAG = 'auto_manual_check_hold';

    public const HIGH_CONFIDENCE_MAX_CHARS = 22;

    public const HIGH_CONFIDENCE_MAX_WORDS = 3;

    public const STATS_SETTING_KEY = 'channels.inbox.gemini_crosscheck_stats';

    public function __construct(
        private InboxAutomationSettings $settings,
        private GeminiClient $gemini,
        private ChannelReplyService $replies,
    ) {}

    /**
     * @return array{last_run_at: ?string, approved: int, rejected: int, held: int, errors: int, recent: list<array{at: string, verdict: string, automation: string, conversation_id: int, customer: string, message: string, proposed: string}>}
     */
    public static function stats(): array
    {
        $defaults = [
            'last_run_at' => null,
            'approved' => 0,
            'rejected' => 0,
            'held' => 0,
            'errors' => 0,
            'recent' => [],
        ];

        $raw = Setting::getValue(self::STATS_SETTING_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            return $defaults;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $defaults;
        }

        return [
            'last_run_at' => is_string($decoded['last_run_at'] ?? null) ? $decoded['last_run_at'] : null,
            'approved' => (int) ($decoded['approved'] ?? 0),
            'rejected' => (int) ($decoded['rejected'] ?? 0),
            'held' => (int) ($decoded['held'] ?? 0),
            'errors' => (int) ($decoded['errors'] ?? 0),
            'recent' => is_array($decoded['recent'] ?? null) ? array_values($decoded['recent']) : [],
        ];
    }

    public const HUMAN_TAKEOVER_MINUTES = 15;

    public static function markHumanReplied(int $conversationId): void
    {
        if ($conversationId > 0) {
            Cache::put('inbox:human-takeover:'.$conversationId, true, now()->addMinutes(self::HUMAN_TAKEOVER_MINUTES));
        }
    }

    public static function isHumanActive(int $conversationId): bool
    {
        return $conversationId > 0 && Cache::has('inbox:human-takeover:'.$conversationId);
    }

    public static function isInboundMessageClaimed(int $inboundMessageId): bool
    {
        return $inboundMessageId > 0 && Cache::has('inbox:auto-replied-msg:'.$inboundMessageId);
    }

    public static function claimInboundMessage(int $inboundMessageId): bool
    {
        if ($inboundMessageId <= 0) {
            return true;
        }

        return Cache::add('inbox:auto-replied-msg:'.$inboundMessageId, true, now()->addMinutes(5));
    }

    /**
     * 3-Gate auto-reply context check:
     * - Human takeover guard: pauses auto-replies for 15 minutes after a human moderator replies.
     * - Single-winner lock: guarantees at most ONE automation replies to a given inbound message.
     * - Gate 1: Short, unambiguous messages without an active/dispatched order pass immediately (0 API cost).
     * - Gate 2: Longer, multi-sentence, or active-order messages are cross-checked by Gemini in context.
     * - Gate 3: If Gemini rejects the reply and flags manual check needed, sends a polite hold message
     *           (at most once per 60 minutes, skipping casual acknowledgements).
     */
    public function approveOrHold(
        ChannelConversation $conversation,
        ChannelMessage $inbound,
        string $proposedReply,
        string $automationName,
    ): bool {
        if (self::isHumanActive((int) $conversation->id)) {
            return false;
        }

        if (self::isInboundMessageClaimed((int) $inbound->id)) {
            return false;
        }

        if (! $this->settings->enabled(InboxAutomationSettings::GEMINI_CROSSCHECK)) {
            return self::claimInboundMessage((int) $inbound->id);
        }

        $body = trim((string) ($inbound->body ?? ''));
        if ($body === '') {
            return self::claimInboundMessage((int) $inbound->id);
        }

        // Gate 1: High-confidence fast path (short single-sentence message, no active dispatched order).
        if ($this->isHighConfidenceLocal($conversation, $body)) {
            return self::claimInboundMessage((int) $inbound->id);
        }

        // Gate 2: Gemini context cross-check.
        if (! $this->gemini->isConfigured()) {
            return false;
        }

        $verdict = $this->askGemini($conversation, $inbound, $proposedReply, $automationName);
        if ($verdict['appropriate'] === true) {
            if (! self::claimInboundMessage((int) $inbound->id)) {
                return false;
            }

            $this->recordStat('approved', $this->buildAuditEntry('approved', $conversation, $body, $proposedReply, $automationName));

            return true;
        }

        if ($verdict['errored'] ?? false) {
            $this->recordStat('errors', $this->buildAuditEntry('error', $conversation, $body, $proposedReply, $automationName));

            return false;
        }

        // Gate 3: Manual check needed — send polite wait message once per cooldown window,
        // but ONLY if no other automation already replied to this inbound message.
        $held = false;
        if ($verdict['needs_manual_check'] === true && self::claimInboundMessage((int) $inbound->id)) {
            $held = $this->maybeSendHoldMessage($conversation, $inbound, $body);
        }

        $this->recordStat(
            'rejected',
            $this->buildAuditEntry($held ? 'held' : 'rejected', $conversation, $body, $proposedReply, $automationName),
            incrementHeld: $held,
        );

        return false;
    }

    public function isHighConfidenceLocal(ChannelConversation $conversation, string $body): bool
    {
        if (mb_strlen($body, 'UTF-8') > self::HIGH_CONFIDENCE_MAX_CHARS) {
            return false;
        }

        $words = preg_split('/\s+/u', trim($body), -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($words) || count($words) > self::HIGH_CONFIDENCE_MAX_WORDS) {
            return false;
        }

        // Multi-sentence messages (sentence-ending punctuation followed by more text) go to Gate 2.
        if (preg_match('/[।.!?]\s*\S/u', $body) === 1) {
            return false;
        }

        if ($this->hasActiveDispatchedOrder($conversation)) {
            return false;
        }

        return true;
    }

    /**
     * @return array{appropriate: bool, needs_manual_check: bool}
     */
    private function askGemini(
        ChannelConversation $conversation,
        ChannelMessage $inbound,
        string $proposedReply,
        string $automationName,
    ): array {
        $recent = ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->limit(12)
            ->get(['direction', 'body', 'sent_at'])
            ->reverse()
            ->values();

        $transcriptLines = [];
        foreach ($recent as $msg) {
            $role = $msg->direction === ChannelMessage::DIRECTION_INBOUND ? 'Customer' : 'Shop';
            $text = trim((string) ($msg->body ?? ''));
            if ($text !== '') {
                $transcriptLines[] = "{$role}: {$text}";
            }
        }

        $orderNote = $this->hasActiveDispatchedOrder($conversation)
            ? 'Customer currently has an active/dispatched order in transit.'
            : 'No active dispatched order.';

        $systemPrompt = <<<'PROMPT'
You are a strict quality-control gate for an online jewelry shop (সুন্দরিতমা) Messenger inbox in Bangladesh.
Decide whether a proposed automated Bangla reply DIRECTLY and accurately answers the customer's LATEST message given the conversation history and order status.
Reject the reply (appropriate=false) if:
- The proposed reply does NOT directly answer the customer's specific question (for example: customer asks about advance payment / delivery charge / discount / combined total / color / size / another product, and the proposed reply only asks for order details or gives a generic stock/price reply).
- The customer is talking about an existing parcel/delivery issue rather than asking a pre-purchase policy question.
- The customer is asking a different question (e.g., asking if a color is available vs color guarantee, or asking if advance is required vs how to place an order).
- Sending the proposed reply would sound robotic, off-topic, or cause miscommunication.

Respond ONLY with JSON: {"appropriate": true|false, "needs_manual_check": true|false}
Set needs_manual_check=true ONLY when appropriate=false AND the customer's latest message genuinely requires a human staff reply (not just "ok", "thanks", "হুম", "আচ্ছা").
PROMPT;

        $userPrompt = implode("\n", [
            "Order context: {$orderNote}",
            "Automation: {$automationName}",
            '',
            'Recent conversation:',
            implode("\n", $transcriptLines),
            '',
            'Latest customer message: '.trim((string) ($inbound->body ?? '')),
            "Proposed automated reply: {$proposedReply}",
        ]);

        try {
            $json = $this->gemini->generateJson($systemPrompt, $userPrompt, [
                'temperature' => 0.0,
            ]);

            return [
                'appropriate' => (bool) ($json['appropriate'] ?? false),
                'needs_manual_check' => (bool) ($json['needs_manual_check'] ?? false),
            ];
        } catch (Throwable $e) {
            Log::warning('Inbox Gemini context cross-check failed.', [
                'conversation_id' => $conversation->id,
                'message_id' => $inbound->id,
                'automation' => $automationName,
                'error' => $e->getMessage(),
            ]);

            return [
                'appropriate' => false,
                'needs_manual_check' => false,
                'errored' => true,
            ];
        }
    }

    private function maybeSendHoldMessage(ChannelConversation $conversation, ChannelMessage $inbound, string $body): bool
    {
        if ($this->isCasualAcknowledgement($body)) {
            return false;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return false;
        }

        $cooldownKey = $this->holdCooldownKey((int) $conversation->id);
        if (Cache::has($cooldownKey)) {
            return false;
        }

        $result = $this->replies->sendText(
            $conversation,
            self::HOLD_MESSAGE,
            false,
            $inbound,
        );

        $stored = $result['message'] ?? null;
        if (! ($result['ok'] ?? false) || ! $stored instanceof ChannelMessage) {
            return false;
        }

        $payload = is_array($stored->raw_payload) ? $stored->raw_payload : [];
        $payload[self::RAW_HOLD_FLAG] = true;
        $stored->forceFill(['raw_payload' => $payload])->save();

        Cache::put($cooldownKey, now()->toIso8601String(), now()->addMinutes(self::HOLD_COOLDOWN_MINUTES));

        return true;
    }

    /**
     * @return array{at: string, verdict: string, automation: string, conversation_id: int, customer: string, message: string, proposed: string}
     */
    private function buildAuditEntry(
        string $verdict,
        ChannelConversation $conversation,
        string $message,
        string $proposedReply,
        string $automationName,
    ): array {
        return [
            'at' => now()->toIso8601String(),
            'verdict' => $verdict,
            'automation' => $automationName,
            'conversation_id' => (int) $conversation->id,
            'customer' => trim((string) ($conversation->customer_name ?? 'Customer')),
            'message' => mb_strimwidth(preg_replace('/\s+/u', ' ', $message) ?? $message, 0, 120, '…', 'UTF-8'),
            'proposed' => mb_strimwidth(preg_replace('/\s+/u', ' ', $proposedReply) ?? $proposedReply, 0, 120, '…', 'UTF-8'),
        ];
    }

    /**
     * @param  array{at: string, verdict: string, automation: string, conversation_id: int, customer: string, message: string, proposed: string}|null  $entry
     */
    private function recordStat(string $field, ?array $entry = null, bool $incrementHeld = false): void
    {
        try {
            $stats = self::stats();
            $stats['last_run_at'] = now()->toIso8601String();
            if (array_key_exists($field, $stats) && is_int($stats[$field])) {
                $stats[$field]++;
            }
            if ($incrementHeld) {
                $stats['held']++;
            }
            if ($entry !== null) {
                array_unshift($stats['recent'], $entry);
                $stats['recent'] = array_slice($stats['recent'], 0, 30);
            }

            Setting::putValue(
                self::STATS_SETTING_KEY,
                json_encode($stats, JSON_UNESCAPED_UNICODE),
                'channels',
            );
        } catch (Throwable) {
            // Never let stats persistence break inbox reply flow.
        }
    }

    private function hasActiveDispatchedOrder(ChannelConversation $conversation): bool
    {
        return Order::query()
            ->where('channel_conversation_id', $conversation->id)
            ->whereIn('status', ['dispatched', 'shipped'])
            ->exists();
    }

    private function isCasualAcknowledgement(string $body): bool
    {
        $compact = preg_replace('/[\s\p{P}]+/u', '', mb_strtolower($body, 'UTF-8')) ?? '';
        if ($compact === '') {
            return true;
        }

        return in_array($compact, [
            'ok', 'okay', 'oky', 'k', 'hmm', 'hm', 'yes', 'no', 'thanks', 'thankyou', 'tq', 'thx',
            'ওকে', 'আচ্ছা', 'হুম', 'হুঁ', 'ধন্যবাদ', 'ঠিকআছে', 'জি', 'হ্যাঁ', 'না',
        ], true);
    }

    private function holdCooldownKey(int $conversationId): string
    {
        return 'inbox-manual-check-hold:conversation:'.$conversationId;
    }
}
