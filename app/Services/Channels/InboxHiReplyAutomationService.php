<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxHiReplyAutomationService
{
    public const BODY = 'হ্যালো, সুন্দরিতমায় স্বাগতম! কোনো প্রোডাক্টের দাম জানতে বা অর্ডার করতে ছবি পাঠিয়ে দিন 😊';

    public const SALAAM_BODY = 'ওয়ালাইকুম আসসালাম! সুন্দরিতমায় স্বাগতম, কোনো প্রোডাক্টের দাম জানতে বা অর্ডার করতে ছবি পাঠিয়ে দিন 😊';

    public const RAW_FLAG = 'auto_hi_reply';

    /**
     * Conversation ids already queued this HTTP request.
     *
     * @var array<int, true>
     */
    private static array $scheduled = [];

    public function __construct(
        private InboxAutomationSettings $settings,
        private InboxQuickReplyMatcher $matcher,
        private ChannelReplyService $replies,
    ) {}

    public static function scheduleAfterInbound(ChannelConversation $conversation, ChannelMessage $message): void
    {
        if ($message->direction !== ChannelMessage::DIRECTION_INBOUND) {
            return;
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        if (! app(InboxAutomationSettings::class)->enabled(InboxAutomationSettings::HI_REPLY)) {
            return;
        }

        if ($message->isImageAttachment() && ! $message->isStickerAttachment()) {
            return;
        }

        if (! self::isSalaam((string) ($message->body ?? '')) && ! app(InboxQuickReplyMatcher::class)->isHiAsk($message)) {
            return;
        }

        $conversationId = (int) $conversation->id;
        $messageId = (int) $message->id;
        if ($conversationId <= 0 || $messageId <= 0 || isset(self::$scheduled[$conversationId])) {
            return;
        }

        if (self::$scheduled === []) {
            app()->terminating(static function (): void {
                self::$scheduled = [];
            });
        }

        self::$scheduled[$conversationId] = true;

        dispatch(function () use ($conversationId, $messageId): void {
            try {
                app(self::class)->replyFromIds($conversationId, $messageId);
            } catch (Throwable $e) {
                Log::warning('Inbox hi-reply automation failed.', [
                    'conversation_id' => $conversationId,
                    'message_id' => $messageId,
                    'error' => $e->getMessage(),
                ]);
            }
        })->afterResponse();
    }

    public function replyFromIds(int $conversationId, int $messageId): ?ChannelMessage
    {
        $conversation = ChannelConversation::query()->find($conversationId);
        $message = ChannelMessage::query()->find($messageId);
        if (! $conversation || ! $message) {
            return null;
        }

        return $this->reply($conversation, $message);
    }

    public static function isSalaam(string $body): bool
    {
        $normalized = mb_strtolower(trim($body), 'UTF-8');
        if ($normalized === '') {
            return false;
        }

        return (bool) preg_match(
            '/(আসসালাম|আস্সালাম|সালাম|আলাইকুম|\bass?alaa?m[uo]?\b|\bsalaa?m\b|\bslm\b|\balaikum\b|\balaykum\b)/iu',
            $normalized
        );
    }

    public function reply(ChannelConversation $conversation, ChannelMessage $message): ?ChannelMessage
    {
        if (! $this->settings->enabled(InboxAutomationSettings::HI_REPLY)) {
            return null;
        }

        $isSalaam = self::isSalaam((string) ($message->body ?? ''));

        if (! $isSalaam && ! $this->matcher->isHiAsk($message)) {
            return null;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return null;
        }

        return InboxPriceQueryAutomationService::withConversationLock(
            (int) $conversation->id,
            function () use ($conversation, $message, $isSalaam): ?ChannelMessage {
                if ($this->alreadyReplied($conversation, $message, $isSalaam)) {
                    return null;
                }

                $result = $this->replies->sendText(
                    $conversation,
                    $isSalaam ? self::SALAAM_BODY : self::BODY,
                    false,
                    $message,
                );

                $stored = $result['message'] ?? null;
                if (! ($result['ok'] ?? false) || ! $stored instanceof ChannelMessage) {
                    return null;
                }

                $payload = is_array($stored->raw_payload) ? $stored->raw_payload : [];
                $payload[self::RAW_FLAG] = true;
                $stored->forceFill(['raw_payload' => $payload])->save();

                return $stored->fresh();
            },
        );
    }

    private function alreadyReplied(ChannelConversation $conversation, ChannelMessage $inbound, bool $isSalaam = false): bool
    {
        $inboundId = (int) $inbound->id;
        $cutoff = InboxPriceQueryAutomationService::sessionCutoff();

        foreach (ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_OUTBOUND)
            ->get() as $row) {
            if ((int) ($row->reply_to_message_id ?? 0) === $inboundId) {
                return true;
            }

            if ($isSalaam && $this->isMetaWelcomeEcho((string) ($row->body ?? ''))) {
                continue;
            }

            if ($row->sent_at === null || $row->sent_at->greaterThanOrEqualTo($cutoff)) {
                return true;
            }
        }

        return false;
    }

    private function isMetaWelcomeEcho(string $body): bool
    {
        $lower = mb_strtolower(trim($body), 'UTF-8');
        if ($lower === '') {
            return false;
        }

        return str_contains($lower, 'replied to your automated welcome message')
            || str_contains($lower, 'please let us know how we can help you');
    }
}
