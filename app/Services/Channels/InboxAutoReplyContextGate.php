<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Order;
use App\Services\Admin\GeminiClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxAutoReplyContextGate
{
    public const HOLD_MESSAGE = 'জি আপু, একটু সময় দিবেন প্লিজ, আমরা চেক করে জানাচ্ছি।';

    public const HOLD_COOLDOWN_MINUTES = 60;

    public const RAW_HOLD_FLAG = 'auto_manual_check_hold';

    public const HIGH_CONFIDENCE_MAX_CHARS = 45;

    public function __construct(
        private InboxAutomationSettings $settings,
        private GeminiClient $gemini,
        private ChannelReplyService $replies,
    ) {}

    /**
     * 3-Gate auto-reply context check:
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
        if (! $this->settings->enabled(InboxAutomationSettings::GEMINI_CROSSCHECK)) {
            return true;
        }

        $body = trim((string) ($inbound->body ?? ''));
        if ($body === '') {
            return true;
        }

        // Gate 1: High-confidence fast path (short single-sentence message, no active dispatched order).
        if ($this->isHighConfidenceLocal($conversation, $body)) {
            return true;
        }

        // Gate 2: Gemini context cross-check.
        if (! $this->gemini->isConfigured()) {
            return false;
        }

        $verdict = $this->askGemini($conversation, $inbound, $proposedReply, $automationName);
        if ($verdict['appropriate'] === true) {
            return true;
        }

        // Gate 3: Manual check needed — send polite wait message once per cooldown window.
        if ($verdict['needs_manual_check'] === true) {
            $this->maybeSendHoldMessage($conversation, $inbound, $body);
        }

        return false;
    }

    public function isHighConfidenceLocal(ChannelConversation $conversation, string $body): bool
    {
        if (mb_strlen($body, 'UTF-8') > self::HIGH_CONFIDENCE_MAX_CHARS) {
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
            ->limit(6)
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
Decide whether a proposed automated Bangla reply accurately and appropriately answers the customer's LATEST message given the conversation history and order status.
Reject the reply if:
- The customer is talking about an existing parcel/delivery issue rather than asking a pre-purchase policy question.
- The customer is asking a different question (e.g., asking if a color is available vs color guarantee).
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
            ];
        }
    }

    private function maybeSendHoldMessage(ChannelConversation $conversation, ChannelMessage $inbound, string $body): void
    {
        if ($this->isCasualAcknowledgement($body)) {
            return;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return;
        }

        $cooldownKey = $this->holdCooldownKey((int) $conversation->id);
        if (Cache::has($cooldownKey)) {
            return;
        }

        $result = $this->replies->sendText(
            $conversation,
            self::HOLD_MESSAGE,
            false,
            $inbound,
        );

        $stored = $result['message'] ?? null;
        if (! ($result['ok'] ?? false) || ! $stored instanceof ChannelMessage) {
            return;
        }

        $payload = is_array($stored->raw_payload) ? $stored->raw_payload : [];
        $payload[self::RAW_HOLD_FLAG] = true;
        $stored->forceFill(['raw_payload' => $payload])->save();

        Cache::put($cooldownKey, now()->toIso8601String(), now()->addMinutes(self::HOLD_COOLDOWN_MINUTES));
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
