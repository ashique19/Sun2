<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxStockAvailabilityAutomationService
{
    public const RAW_FLAG = 'auto_stock_availability';

    public const BODY_OUT_OF_STOCK = 'দুঃখিত, এই প্রোডাক্টটি বর্তমানে স্টক আউট আছে।';

    public const BODY_IN_STOCK = 'জি, স্টকে আছে! অর্ডার করতে চাইলে নাম, পুরো ঠিকানা ও ফোন নাম্বার দিন।';

    /** @var array<int, true> */
    private static array $scheduled = [];

    public function __construct(
        private ChannelReplyService $replies,
        private InboxQuickReplyMatcher $matcher,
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

        $service = app(self::class);
        if (! $service->shouldHandle($conversation, $message)) {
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
                Log::warning('Inbox stock availability automation failed.', [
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

    public function isMatchedProductOutOfStock(ChannelConversation $conversation, ChannelMessage $inbound): bool
    {
        $product = $this->resolveProduct($conversation, $inbound);

        return $product !== null && (int) $product->stock_quantity <= 0;
    }

    public function looksLikeAvailabilityAsk(string $text): bool
    {
        $normalized = mb_strtolower(trim($text), 'UTF-8');
        if ($normalized === '') {
            return false;
        }

        $compact = preg_replace('/[\s\p{P}]+/u', '', $normalized) ?? '';
        if ($compact === '') {
            return false;
        }

        // Ignore color availability queries (handled by tag-powered color Q&A).
        foreach (['কালার', 'রং', 'রঙ', 'color', 'colour'] as $colorCue) {
            if (str_contains($compact, $colorCue)) {
                return false;
            }
        }

        foreach ([
            'স্টকেআছে', 'স্টকআছে', 'স্টকআউট', 'স্টকেকিআছে',
            'এভেইলেবল', 'এভেলেবল', 'অ্যাভেইলেবল', 'available', 'instock', 'stockache', 'stockout',
            'এটাকিআছে', 'এইটাকিআছে', 'প্রোডাক্টটিকিআছে', 'প্রডাক্টটিকিআছে',
        ] as $cue) {
            if (str_contains($compact, $cue)) {
                return true;
            }
        }

        // "পাওয়া যাবে" / "পাওয়া যাবে" only means stock check for the current product when not preceded by another product name (e.g. "কমলের ভিসা পাওয়া যাবে").
        foreach (['পাওয়াযাবে', 'পাওয়াযাবে'] as $pawaCue) {
            $pos = mb_strpos($compact, $pawaCue, 0, 'UTF-8');
            if ($pos !== false) {
                $prefix = mb_substr($compact, 0, $pos, 'UTF-8');
                $stripped = str_replace([
                    'প্রোডাক্টটি', 'প্রডাক্টটি', 'প্রোডাক্ট', 'প্রডাক্ট',
                    'এইগুলো', 'এগুলো', 'এইটা', 'এটা',
                    'এখন', 'আপু', 'ভাইয়া', 'ভাইয়া', 'প্লিজ', 'please', 'pls',
                    'eita', 'eta', 'কি', 'কী', 'ki',
                ], '', $prefix);

                return $stripped === '';
            }
        }

        return false;
    }

    public function shouldHandle(ChannelConversation $conversation, ChannelMessage $message): bool
    {
        $text = trim((string) ($message->body ?? ''));
        if ($text === '') {
            return false;
        }

        if ($this->looksLikeAvailabilityAsk($text)) {
            return true;
        }

        // If customer wants to order a matched product that is out of stock, intercept and inform them.
        if ($this->matcher->looksLikeOrderProcess($text) && $this->isMatchedProductOutOfStock($conversation, $message)) {
            return true;
        }

        return false;
    }

    public function reply(ChannelConversation $conversation, ChannelMessage $message): ?ChannelMessage
    {
        if (! $this->shouldHandle($conversation, $message)) {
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
                if (! $product) {
                    return null;
                }

                $isOutOfStock = (int) $product->stock_quantity <= 0;
                $body = $isOutOfStock ? self::BODY_OUT_OF_STOCK : self::BODY_IN_STOCK;

                if (! app(InboxAutoReplyContextGate::class)->approveOrHold($conversation, $message, $body, 'stock_availability')) {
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
                $payload['auto_stock_status'] = $isOutOfStock ? 'out_of_stock' : 'in_stock';
                $stored->forceFill(['raw_payload' => $payload])->save();

                return $stored->fresh();
            },
        );
    }

    private function resolveProduct(ChannelConversation $conversation, ChannelMessage $inbound): ?Product
    {
        $productId = (int) ($inbound->matched_product_id ?? 0);

        if ($productId <= 0 && $inbound->reply_to_message_id) {
            $replied = ChannelMessage::query()->find($inbound->reply_to_message_id);
            $productId = (int) ($replied?->matched_product_id ?? 0);
        }

        if ($productId <= 0) {
            $cutoff = now()->subMinutes(30);
            $recent = ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->where('sent_at', '>=', $cutoff)
                ->whereNotNull('matched_product_id')
                ->orderByDesc('id')
                ->first(['matched_product_id']);
            $productId = (int) ($recent?->matched_product_id ?? 0);
        }

        if ($productId <= 0) {
            return null;
        }

        return Product::query()->find($productId);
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
