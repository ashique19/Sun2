<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Automatically sends a single polite Messenger follow-up when Steadfast reports
 * a parcel as "hold", so the customer can receive the rider's call before it returns.
 */
class CourierHoldFollowUpService
{
    public function __construct(
        private readonly ChannelReplyService $replies,
    ) {}

    public function notifyIfEligible(Order $order): bool
    {
        if (! filter_var(config('channels.inbox.auto_hold_followup', true), FILTER_VALIDATE_BOOL)) {
            return false;
        }

        $conversation = $order->channelConversation;
        if (! $conversation instanceof ChannelConversation) {
            return false;
        }

        if ($conversation->channel !== ChannelConversation::CHANNEL_MESSENGER) {
            return false;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return false;
        }

        $guardKey = 'courier-hold-followup:order:'.$order->id;
        if (! Cache::add($guardKey, now()->toIso8601String(), now()->addDays(14))) {
            return false;
        }

        $orderRef = trim((string) ($order->order_number ?: $order->id));
        $message = "আসসালামু আলাইকুম আপু, আপনার অর্ডার #{$orderRef} পার্সেলটি কুরিয়ারে হোল্ড অবস্থায় আছে। রাইডার কল করলে একটু রিসিভ করবেন অথবা কোনো সমস্যা থাকলে আমাদের জানান, আমরা সাহায্য করছি।";

        try {
            $result = $this->replies->sendText($conversation, $message);

            return (bool) ($result['ok'] ?? false);
        } catch (Throwable $e) {
            Log::warning('Courier hold auto follow-up failed.', [
                'order_id' => $order->id,
                'conversation_id' => $conversation->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
