<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\Order;
use App\Services\Admin\AdminAttentionService;
use App\Services\Couriers\CourierTrackingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeliveryFailureFollowUpService
{
    public const KIND_UNREACHABLE = 'unreachable';

    public const KIND_RESCHEDULED = 'rescheduled';

    public const COOLDOWN_HOURS = 12;

    public const WINDOW_START_HOUR_BD = 11;

    public const WINDOW_END_HOUR_BD = 23;

    public function __construct(
        private readonly ChannelReplyService $replies,
        private readonly CourierTrackingService $tracking,
    ) {}

    public static function isWithinBangladeshSendHours(?Carbon $now = null): bool
    {
        $bd = ($now ?? now())->copy()->timezone('Asia/Dhaka');

        return $bd->hour >= self::WINDOW_START_HOUR_BD && $bd->hour < self::WINDOW_END_HOUR_BD;
    }

    public static function classifyTrackingText(?string $text): ?string
    {
        $normalized = mb_strtolower(trim((string) $text), 'UTF-8');
        if ($normalized === '') {
            return null;
        }

        foreach ([
            'unreachable', 'not reachable', 'switched off', 'switch off', 'phone off',
            'didn\'t answer', 'did not answer', 'no answer', 'no response', 'not answering',
            'not picking', 'call not received', 'not received call', 'busy', 'ringing',
            'failed to contact', 'couldn\'t reach', 'could not reach', 'unable to reach',
            'wrong number', 'invalid number', 'number off',
            'ফোন বন্ধ', 'ফোন ধরছে না', 'ফোন রিসিভ', 'যোগাযোগ করা', 'পাওয়া যায়নি', 'পাওয়া যায়নি',
        ] as $cue) {
            if (str_contains($normalized, $cue)) {
                return self::KIND_UNREACHABLE;
            }
        }

        foreach ([
            'reschedul', 're-schedul', 'hold', 'postpon', 'next day', 'tomorrow',
            'not available', 'absent', 'delivery failed', 'failed delivery', 'attempt',
            'couldn\'t deliver', 'could not deliver', 'unable to deliver',
            'হোল্ড', 'রিসিডিউল', 'ব্যর্থ', 'ব্যার্থ',
        ] as $cue) {
            if (str_contains($normalized, $cue)) {
                return self::KIND_RESCHEDULED;
            }
        }

        return null;
    }

    public static function buildMessage(string $kind, ?string $trackingUrl): string
    {
        $url = trim((string) $trackingUrl);

        if ($kind === self::KIND_RESCHEDULED) {
            $body = 'আজকে ডেলিভারির চেষ্টা ব্যার্থ হয়েছে। বিস্তারিত নিচের কুরিয়ার লিংকে...';

            return $url !== '' ? $body."\n".$url : $body;
        }

        $body = 'ডেলিভারি বয় আপনাকে ফোন করে পাচ্ছে না। কলব্যাক করুন প্লিজ।';

        return $url !== '' ? $body."\nকুরিয়ার ট্রেকিং লিংক: ".$url : $body;
    }

    /**
     * @return array{ok: bool, skipped: bool, reason: ?string, kind: ?string}
     */
    public function notify(
        Order $order,
        ?string $trackingText = null,
        bool $manual = false,
        ?Carbon $now = null,
    ): array {
        $now = $now ?? now();

        if (! $manual && ! self::isWithinBangladeshSendHours($now)) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'Outside 8am-8pm BD time.', 'kind' => null];
        }

        $conversation = $order->channelConversation;
        if (! $conversation instanceof ChannelConversation) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'No linked conversation.', 'kind' => null];
        }

        if ($conversation->channel !== ChannelConversation::CHANNEL_MESSENGER) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'Unsupported channel.', 'kind' => null];
        }

        if (! $manual) {
            if (Cache::has($this->cooldownKey($order))) {
                return ['ok' => false, 'skipped' => true, 'reason' => 'Notified within last 12 hours.', 'kind' => null];
            }

            if ($conversation->last_inbound_at !== null
                && $conversation->last_inbound_at->greaterThanOrEqualTo($now->copy()->subHours(self::COOLDOWN_HOURS))) {
                return ['ok' => false, 'skipped' => true, 'reason' => 'Customer replied within last 12 hours.', 'kind' => null];
            }
        }

        $resolvedText = $trackingText;
        if ($resolvedText === null || trim($resolvedText) === '') {
            $resolvedText = $this->latestTrackingText($order);
        }

        $kind = self::classifyTrackingText($resolvedText);
        if ($kind === null) {
            if (! $manual) {
                return ['ok' => false, 'skipped' => true, 'reason' => 'Tracking does not indicate delivery failure.', 'kind' => null];
            }
            $kind = self::KIND_UNREACHABLE;
        }

        $message = self::buildMessage($kind, $order->customerCourierTrackingUrl());

        app(AdminAttentionService::class)->recordSystemAlert(
            fingerprint: 'delivery-failure:order:'.$order->id,
            title: "Delivery failed: Order #{$order->order_number}",
            description: ($kind === self::KIND_UNREACHABLE ? 'Customer unreachable' : 'Delivery rescheduled/failed')
                .($resolvedText !== null && trim($resolvedText) !== '' ? ' — '.trim($resolvedText) : ''),
            data: [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'kind' => $kind,
                'tracking_url' => $order->customerCourierTrackingUrl(),
            ],
        );

        try {
            $result = $this->replies->sendText($conversation, $message, true);
            if (! ($result['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'skipped' => false,
                    'reason' => (string) ($result['error'] ?? 'Failed to send notification.'),
                    'kind' => $kind,
                ];
            }

            Cache::put($this->cooldownKey($order), $now->toIso8601String(), $now->copy()->addHours(self::COOLDOWN_HOURS));

            return ['ok' => true, 'skipped' => false, 'reason' => null, 'kind' => $kind];
        } catch (Throwable $e) {
            Log::warning('Delivery failure follow-up failed.', [
                'order_id' => $order->id,
                'conversation_id' => $conversation->id,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'skipped' => false, 'reason' => $e->getMessage(), 'kind' => $kind];
        }
    }

    /**
     * Periodically poll dispatched orders via courier API (since Steadfast webhooks
     * often miss delivery failure updates) and notify eligible customers.
     *
     * @return array{checked: int, sent: int, skipped: int}
     */
    public function pollDispatchedOrders(?Carbon $now = null): array
    {
        $now = $now ?? now();
        if (! self::isWithinBangladeshSendHours($now)) {
            return ['checked' => 0, 'sent' => 0, 'skipped' => 0];
        }

        $orders = Order::query()
            ->where('status', 'dispatched')
            ->whereNotNull('channel_conversation_id')
            ->with(['channelConversation', 'courier'])
            ->get();

        $checked = 0;
        $sent = 0;
        $skipped = 0;

        foreach ($orders as $order) {
            $checked++;

            $liveText = null;
            try {
                $liveText = $this->tracking->fetchAndRecordLiveStatus($order, false);
            } catch (Throwable $e) {
                Log::info('Courier tracking poll skipped for order.', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }

            $result = $this->notify($order, $liveText, false, $now);
            if ($result['ok']) {
                $sent++;
            } else {
                $skipped++;
            }
        }

        return ['checked' => $checked, 'sent' => $sent, 'skipped' => $skipped];
    }

    private function latestTrackingText(Order $order): string
    {
        $events = $this->tracking->trackingEvents($order);
        if ($events !== []) {
            $latest = $events[0];

            return trim((string) ($latest['message'] ?? $latest['status'] ?? ''));
        }

        return trim((string) ($order->courier_status ?? ''));
    }

    private function cooldownKey(Order $order): string
    {
        return 'delivery-failure-followup:order:'.$order->id;
    }
}
