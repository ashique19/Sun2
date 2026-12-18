<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxEarringIncludedAutomationService
{
    public const RAW_FLAG = 'auto_earring_included';

    public const BODY_YES = 'জি আপু, কানের দুল সহ।';

    public const BODY_NO_PIECE = 'না আপু, কানের দুল ছাড়া শুধু মালা।';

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
        if ($text === '' || ! app(InboxQuickReplyMatcher::class)->looksLikeEarringIncludedAsk($text)) {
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
                Log::warning('Inbox earring-included automation failed.', [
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
        if ($text === '' || ! $this->matcher->looksLikeEarringIncludedAsk($text)) {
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

                $product = $this->resolveProduct($conversation, $message);
                if (! $product || ! self::isNecklaceProduct($product)) {
                    return null;
                }

                $body = null;
                if (self::includesEarrings($product)) {
                    $body = self::BODY_YES;
                } elseif (self::isPerPieceUnit($product)) {
                    $body = self::BODY_NO_PIECE;
                }

                if ($body === null) {
                    return null;
                }

                if (! app(InboxAutoReplyContextGate::class)->approveOrHold($conversation, $message, $body, 'earring_included')) {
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

    public static function includesEarrings(Product $product): bool
    {
        $unit = mb_strtolower(trim((string) ($product->price_unit ?? '')), 'UTF-8');
        if ($unit === '') {
            return false;
        }

        if (str_contains($unit, 'সেট') || preg_match('/\bset\b/i', $unit) === 1) {
            return true;
        }

        if (str_contains($unit, 'মালা') && str_contains($unit, 'দুল')) {
            return true;
        }

        if (str_contains($unit, 'necklace') && (str_contains($unit, 'earring') || str_contains($unit, 'earing'))) {
            return true;
        }

        return false;
    }

    public static function isPerPieceUnit(Product $product): bool
    {
        $unit = mb_strtolower(trim((string) ($product->price_unit ?? '')), 'UTF-8');
        if ($unit === '' || $unit === 'পিস') {
            return true;
        }

        return preg_match('/\b(piece|pcs?|per\s*piece)\b/i', $unit) === 1;
    }

    public static function isNecklaceProduct(Product $product): bool
    {
        $haystack = mb_strtolower(trim(implode(' ', [
            (string) ($product->category?->name ?? ''),
            (string) ($product->category?->slug ?? ''),
            (string) ($product->name ?? ''),
            (string) ($product->price_unit ?? ''),
        ])), 'UTF-8');

        if ($haystack === '') {
            return false;
        }

        foreach ([
            'necklace', 'choker', 'chokar', 'sitahar', 'shitahar', 'pendant', 'locket', 'mala', 'alchora', 'alchhora',
            'নেকলেস', 'মালা', 'চোকার', 'সীতাহার', 'লকেট', 'পেন্ডেন্ট', 'আলছড়া', 'আলছড়া',
        ] as $cue) {
            if (str_contains($haystack, $cue)) {
                return true;
            }
        }

        return preg_match('/\b(haar|har|chain)\b/i', $haystack) === 1
            || str_contains($haystack, 'হার')
            || str_contains($haystack, 'চেইন');
    }

    private function resolveProduct(ChannelConversation $conversation, ChannelMessage $inbound): ?Product
    {
        $productId = (int) ($inbound->matched_product_id ?? 0);

        if ($productId <= 0 && $inbound->reply_to_message_id) {
            $replied = ChannelMessage::query()->find($inbound->reply_to_message_id);
            $productId = $this->productIdFromMessage($replied);
        }

        if ($productId <= 0) {
            $recent = ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->where('sent_at', '>=', now()->subHours(24))
                ->orderByDesc('id')
                ->limit(25)
                ->get(['id', 'matched_product_id', 'raw_payload']);

            foreach ($recent as $msg) {
                $productId = $this->productIdFromMessage($msg);
                if ($productId > 0) {
                    break;
                }
            }
        }

        if ($productId <= 0) {
            return null;
        }

        return Product::query()->with('category')->find($productId);
    }

    private function productIdFromMessage(?ChannelMessage $message): int
    {
        if (! $message) {
            return 0;
        }

        $matched = (int) ($message->matched_product_id ?? 0);
        if ($matched > 0) {
            return $matched;
        }

        $payload = is_array($message->raw_payload) ? $message->raw_payload : [];

        return (int) ($payload[InboxPriceQueryAutomationService::RAW_PRICED_PRODUCT_ID] ?? 0);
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
