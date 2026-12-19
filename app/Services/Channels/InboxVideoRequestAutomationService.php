<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxVideoRequestAutomationService
{
    public const RAW_FLAG = 'auto_video_request';

    public const BODY_NO_VIDEO = 'দুঃখিত, এই প্রোডাক্টটির ভিডিও এই মুহূর্তে নেই। অনুগ্রহ করে প্রোডাক্টটির ছবিগুলো দেখে নিন—ছবিগুলো সরাসরি তোলা, বাস্তবেও একই রকম দেখতে পাবেন।';

    /**
     * Conversation ids already queued this HTTP request.
     *
     * @var array<int, true>
     */
    private static array $scheduled = [];

    public function __construct(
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

        if ($message->isImageAttachment() && ! $message->isStickerAttachment()) {
            return;
        }

        $text = trim((string) ($message->body ?? ''));
        if ($text === '' || ! app(InboxQuickReplyMatcher::class)->looksLikeVideoRequest($text)) {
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
                Log::warning('Inbox video-request automation failed.', [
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

    public function reply(ChannelConversation $conversation, ChannelMessage $message): ?ChannelMessage
    {
        if ($message->direction !== ChannelMessage::DIRECTION_INBOUND) {
            return null;
        }

        $text = trim((string) ($message->body ?? ''));
        if ($text === '' || ! $this->matcher->looksLikeVideoRequest($text)) {
            return null;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return null;
        }

        return InboxPriceQueryAutomationService::withConversationLock(
            (int) $conversation->id,
            function () use ($conversation, $message): ?ChannelMessage {
                if ($this->alreadyReplied($conversation, $message)) {
                    return null;
                }

                $videoUrl = $this->resolveProductVideoUrl($conversation, $message);
                $body = $videoUrl !== null
                    ? "জি, এই প্রোডাক্টটির ভিডিও এখানে দেখতে পারবেন:\n{$videoUrl}"
                    : self::BODY_NO_VIDEO;

                if (! app(InboxAutoReplyContextGate::class)->approveOrHold($conversation, $message, $body, 'video_request')) {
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

    private function resolveProductVideoUrl(ChannelConversation $conversation, ChannelMessage $inbound): ?string
    {
        $productId = (int) ($inbound->matched_product_id ?? 0);

        if ($productId <= 0 && $inbound->reply_to_message_id) {
            $replied = ChannelMessage::query()->find($inbound->reply_to_message_id);
            $productId = (int) ($replied?->matched_product_id ?? 0);
        }

        if ($productId <= 0) {
            $productId = (int) (ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->where('sent_at', '>=', now()->subHours(24))
                ->whereNotNull('matched_product_id')
                ->orderByDesc('id')
                ->value('matched_product_id') ?? 0);
        }

        if ($productId <= 0) {
            return null;
        }

        $url = trim((string) (Product::query()->whereKey($productId)->value('video_url') ?? ''));

        return $url !== '' ? $url : null;
    }

    private function alreadyReplied(ChannelConversation $conversation, ChannelMessage $inbound): bool
    {
        $inboundId = (int) $inbound->id;

        return ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_OUTBOUND)
            ->where('reply_to_message_id', $inboundId)
            ->exists();
    }
}
