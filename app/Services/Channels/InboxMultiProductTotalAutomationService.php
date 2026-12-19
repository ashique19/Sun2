<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxMultiProductTotalAutomationService
{
    public const RAW_FLAG = 'auto_multi_product_total';

    public const BODY_MANUAL_CHECK = 'জি, একটু সময় দিবেন প্লিজ, আপনার সবগুলো প্রোডাক্ট চেক করে মোট হিসাব জানাচ্ছি।';

    /** @var array<int, true> */
    private static array $scheduled = [];

    public function __construct(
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

        $service = app(self::class);
        if (! $service->looksLikeTotalAsk((string) ($message->body ?? ''))) {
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
                Log::warning('Inbox multi-product total automation failed.', [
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

    public function looksLikeTotalAsk(string $text): bool
    {
        $compact = preg_replace('/[\s\p{P}]+/u', '', mb_strtolower(trim($text), 'UTF-8')) ?? '';
        if ($compact === '') {
            return false;
        }

        foreach ([
            'মোটকত', 'সবগুলোমিলেকত', 'সবমিলেকত', 'টোটালকত', 'সর্বমোটকত',
            'totalkoto', 'motkoto', 'shobmilekoto', 'sobmilekoto', 'alltotal', 'totalprice',
        ] as $cue) {
            if (str_contains($compact, $cue)) {
                return true;
            }
        }

        return false;
    }

    public function reply(ChannelConversation $conversation, ChannelMessage $message): ?ChannelMessage
    {
        $text = trim((string) ($message->body ?? ''));
        if (! $this->looksLikeTotalAsk($text)) {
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

                $cutoff = now()->subHours(24);
                $photos = ChannelMessage::query()
                    ->where('channel_conversation_id', $conversation->id)
                    ->where('direction', ChannelMessage::DIRECTION_INBOUND)
                    ->where('sent_at', '>=', $cutoff)
                    ->orderBy('id')
                    ->get()
                    ->filter(fn (ChannelMessage $m): bool => $m->isImageAttachment() && ! $m->isStickerAttachment())
                    ->values();

                if ($photos->count() < 2) {
                    return null;
                }

                // If ANY photo is unmatched / low-confidence, do NOT guess — hand off politely to staff.
                $productCounts = [];
                foreach ($photos as $photo) {
                    $pid = (int) ($photo->matched_product_id ?? 0);
                    if ($pid <= 0) {
                        return $this->sendChecked($conversation, $message, self::BODY_MANUAL_CHECK, 'manual_review');
                    }
                    $productCounts[$pid] = ($productCounts[$pid] ?? 0) + 1;
                }

                $products = Product::query()
                    ->whereIn('id', array_keys($productCounts))
                    ->get(['id', 'name', 'price'])
                    ->keyBy('id');

                if ($products->count() !== count($productCounts)) {
                    return $this->sendChecked($conversation, $message, self::BODY_MANUAL_CHECK, 'manual_review');
                }

                $lines = ['আপনার পাঠানো প্রোডাক্টগুলোর হিসাব:'];
                $index = 1;
                $grandTotal = 0.0;

                foreach ($productCounts as $pid => $qty) {
                    $product = $products->get($pid);
                    $unitPrice = (float) $product->price;
                    $lineTotal = $unitPrice * $qty;
                    $grandTotal += $lineTotal;
                    $lines[] = sprintf(
                        '%d. %s (%dটি) — ৳%s',
                        $index++,
                        $product->name,
                        $qty,
                        number_format($lineTotal, 0),
                    );
                }

                $lines[] = '';
                $lines[] = 'মোট প্রোডাক্ট মূল্য: ৳'.number_format($grandTotal, 0).' (ডেলিভারি চার্জ আলাদা)।';
                $lines[] = 'কোনো পরিবর্তন বা প্রশ্ন থাকলে জানাবেন প্লিজ।';

                return $this->sendChecked($conversation, $message, implode("\n", $lines), 'calculated');
            },
        );
    }

    private function sendChecked(
        ChannelConversation $conversation,
        ChannelMessage $inbound,
        string $body,
        string $mode,
    ): ?ChannelMessage {
        if (! app(InboxAutoReplyContextGate::class)->approveOrHold($conversation, $inbound, $body, 'multi_product_total')) {
            return null;
        }

        $result = $this->replies->sendText(
            $conversation,
            $body,
            false,
            $inbound,
        );

        $stored = $result['message'] ?? null;
        if (! ($result['ok'] ?? false) || ! $stored instanceof ChannelMessage) {
            return null;
        }

        $payload = is_array($stored->raw_payload) ? $stored->raw_payload : [];
        $payload[self::RAW_FLAG] = true;
        $payload['auto_multi_total_mode'] = $mode;
        $stored->forceFill(['raw_payload' => $payload])->save();

        return $stored->fresh();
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
