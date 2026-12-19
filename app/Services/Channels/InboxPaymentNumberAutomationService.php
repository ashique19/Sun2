<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxPaymentNumberAutomationService
{
    public const RAW_FLAG = 'auto_payment_number';

    public const BODY_SETTING_KEY = 'channels.inbox.payment_number_body';

    /** @var array<int, true> */
    private static array $scheduled = [];

    public function __construct(
        private ChannelReplyService $replies,
    ) {}

    public static function replyBody(): string
    {
        return trim((string) Setting::getValue(self::BODY_SETTING_KEY, ''));
    }

    public static function saveReplyBody(string $body): void
    {
        Setting::putValue(self::BODY_SETTING_KEY, trim($body), 'channels');
    }

    public static function scheduleAfterInbound(ChannelConversation $conversation, ChannelMessage $message): void
    {
        if ($message->direction !== ChannelMessage::DIRECTION_INBOUND) {
            return;
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        if ($message->isImageAttachment() && ! $message->isStickerAttachment()) {
            return;
        }

        if (self::replyBody() === '') {
            return;
        }

        $service = app(self::class);
        if (! $service->shouldHandle($message)) {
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
                Log::warning('Inbox payment number automation failed.', [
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

    public function shouldHandle(ChannelMessage $message): bool
    {
        $text = trim((string) ($message->body ?? ''));
        if ($text === '') {
            return false;
        }

        $compact = preg_replace('/[\s\p{P}]+/u', '', mb_strtolower($text, 'UTF-8')) ?? '';
        if ($compact === '') {
            return false;
        }

        // Ignore messages where the customer is sending their own phone number.
        $digitsOnly = preg_replace('/\D+/', '', $text) ?? '';
        if (preg_match('/(?:88)?01[3-9]\d{8}/', $digitsOnly) === 1) {
            return false;
        }

        $hasWalletCue = false;
        foreach (['বিকাশ', 'নগদ', 'রকেট', 'bkash', 'nagad', 'rocket', 'payment', 'পেমেন্ট', 'এডভান্স', 'অ্যাডভান্স'] as $cue) {
            if (str_contains($compact, $cue)) {
                $hasWalletCue = true;
                break;
            }
        }

        $hasNumberAsk = false;
        foreach ([
            'নাম্বার', 'নম্বর', 'number', 'numbar', 'no',
            'কোননাম্বারে', 'কোননম্বরে', 'কোথায়পাঠাবো', 'কোথায়পাঠাবো', 'কিসেপাঠাবো', 'কিভাবেপাঠাবো',
        ] as $cue) {
            if (str_contains($compact, $cue)) {
                $hasNumberAsk = true;
                break;
            }
        }

        return $hasWalletCue && $hasNumberAsk;
    }

    public function reply(ChannelConversation $conversation, ChannelMessage $message): ?ChannelMessage
    {
        $body = self::replyBody();
        if ($body === '' || ! $this->shouldHandle($message)) {
            return null;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return null;
        }

        return InboxPriceQueryAutomationService::withConversationLock(
            (int) $conversation->id,
            function () use ($conversation, $message, $body): ?ChannelMessage {
                if ($this->alreadyReplied($conversation, $message)) {
                    return null;
                }

                if (! app(InboxAutoReplyContextGate::class)->approveOrHold($conversation, $message, $body, 'payment_number')) {
                    return null;
                }

                $result = $this->replies->sendText(
                    $conversation,
                    $body,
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

    private function alreadyReplied(ChannelConversation $conversation, ChannelMessage $inbound): bool
    {
        return ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_OUTBOUND)
            ->where('reply_to_message_id', $inbound->id)
            ->exists();
    }
}
