<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Order;
use App\Services\Admin\InboxRecentOrders;
use App\Services\Couriers\SteadfastApiClient;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ChannelOrderDraftCatcher
{
    /**
     * Admin "New" (new + confirmed) and "Dispatched" — do not auto-draft another order.
     *
     * @var list<string>
     */
    public const BLOCKING_STATUSES = ['new', 'confirmed', 'dispatched'];

    /**
     * Conversation ids already queued this HTTP request.
     *
     * @var array<int, true>
     */
    private static array $scheduled = [];

    public function __construct(
        private ChannelOrderIntentGate $gate,
        private ChannelOrderDraftService $drafts,
        private InboxRecentOrders $recentOrders,
    ) {}

    /**
     * After the webhook response, parse a draft when the intent gate passes.
     * Never confirms or dispatches.
     */
    public static function scheduleAfterInbound(ChannelConversation $conversation): void
    {
        if (! config('channels.ai_draft.catch_on_inbound', true)) {
            return;
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        $conversationId = (int) $conversation->id;
        if ($conversationId <= 0 || isset(self::$scheduled[$conversationId])) {
            return;
        }

        if (self::$scheduled === []) {
            app()->terminating(static function (): void {
                self::$scheduled = [];
            });
        }

        self::$scheduled[$conversationId] = true;

        dispatch(function () use ($conversationId): void {
            try {
                app(self::class)->catchFromId($conversationId);
            } catch (Throwable $e) {
                Log::warning('Inbox draft catcher failed.', [
                    'conversation_id' => $conversationId,
                    'error' => $e->getMessage(),
                ]);
            }
        })->afterResponse();
    }

    public function catchFromId(int $conversationId): ?Order
    {
        $conversation = ChannelConversation::query()->find($conversationId);

        return $conversation ? $this->catch($conversation) : null;
    }

    public function catch(ChannelConversation $conversation): ?Order
    {
        if (! config('channels.ai_draft.catch_on_inbound', true)) {
            return null;
        }

        if (! $this->gate->passes($conversation)) {
            return null;
        }

        $conversation->loadMissing(['messages', 'draftOrder', 'user']);
        $blocking = $this->recentOrders->blockingOpenOrders(
            $conversation,
            $this->inboundPhones($conversation),
        );
        if ($blocking->isNotEmpty()) {
            $this->rememberBlock($conversation, $blocking->first());

            return null;
        }

        $this->clearBlock($conversation);

        $wasNewDraft = $conversation->draftOrder === null;
        $order = $this->drafts->syncDraftFromConversation($conversation);
        if (! $order || ! $order->isAiDraft()) {
            return $order;
        }

        $meta = is_array($order->ai_parse_meta) ? $order->ai_parse_meta : [];
        $meta['caught_via'] = 'intent_gate';

        $phone = trim((string) ($order->phone ?? ''));
        $fraud = $phone !== '' ? $this->checkSteadfastFraud($phone) : null;
        if ($fraud !== null) {
            $meta['steadfast_fraud'] = $fraud;
        }
        $isBadRecord = (bool) ($fraud['is_bad'] ?? false);

        $ackBody = 'ধন্যবাদ! আপনার তথ্য পেয়েছি, শীঘ্রই অর্ডার কনফার্ম করে জানাচ্ছি।';
        $alreadySentAck = ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_OUTBOUND)
            ->where('sent_at', '>=', now()->subHours(24))
            ->where('body', $ackBody)
            ->exists();

        if (
            $wasNewDraft
            && ! $isBadRecord
            && ! $alreadySentAck
            && $phone !== ''
            && $conversation->isWithinMessagingWindow()
            && $this->hasRecentInboundPhone($conversation)
            && ! $this->latestInboundLooksLikeComplaint($conversation)
        ) {
            try {
                $result = app(ChannelReplyService::class)->sendText(
                    $conversation,
                    $ackBody,
                );
                if (($result['ok'] ?? false) && ($stored = $result['message'] ?? null) instanceof ChannelMessage) {
                    $payload = is_array($stored->raw_payload) ? $stored->raw_payload : [];
                    $payload['auto_draft_received'] = true;
                    $stored->forceFill(['raw_payload' => $payload])->save();
                    $meta['draft_received_ack_sent'] = true;
                }
            } catch (Throwable $e) {
                Log::warning('Inbox draft received acknowledgement failed.', [
                    'conversation_id' => $conversation->id,
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $order->forceFill(['ai_parse_meta' => $meta])->save();

        return $order->fresh(['items']);
    }

    /**
     * Tiered minimum success-rate rule:
     * - 1–3 orders: 66%
     * - 4–6 orders: 75%
     * - 7–10 orders: 80%
     * - 11+ orders: 90%
     *
     * @param  array<string, mixed>  $stats
     * @return array{total: int, delivered: int, cancelled: int, delivery_ratio: int, cancellation_ratio: int, min_required_ratio: int, is_bad: bool}
     */
    public static function evaluateSteadfastRecord(array $stats): array
    {
        $delivered = (int) ($stats['total_delivered'] ?? $stats['delivered_count'] ?? 0);
        $cancelled = (int) ($stats['total_cancelled'] ?? $stats['cancelled_count'] ?? 0);
        $total = $delivered + $cancelled;

        $deliveryRatio = isset($stats['delivery_ratio']) && is_numeric($stats['delivery_ratio'])
            ? (int) $stats['delivery_ratio']
            : ($total > 0 ? (int) floor(($delivered / $total) * 100) : 100);

        $cancellationRatio = isset($stats['cancellation_ratio']) && is_numeric($stats['cancellation_ratio'])
            ? (int) $stats['cancellation_ratio']
            : ($total > 0 ? max(0, 100 - $deliveryRatio) : 0);

        $minRequired = match (true) {
            $total <= 0 => 0,
            $total <= 3 => 66,
            $total <= 6 => 75,
            $total <= 10 => 80,
            default => 90,
        };

        return [
            'total' => $total,
            'delivered' => $delivered,
            'cancelled' => $cancelled,
            'delivery_ratio' => $deliveryRatio,
            'cancellation_ratio' => $cancellationRatio,
            'min_required_ratio' => $minRequired,
            'is_bad' => $total > 0 && $deliveryRatio < $minRequired,
        ];
    }

    /**
     * @return array{total: int, delivered: int, cancelled: int, delivery_ratio: int, cancellation_ratio: int, min_required_ratio: int, is_bad: bool}|null
     */
    private function checkSteadfastFraud(string $phone): ?array
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        $cacheKey = 'steadfast-fraud-check:'.$digits;
        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);

            return is_array($cached) ? $cached : null;
        }

        try {
            $stats = app(SteadfastApiClient::class)->fraudCheck($phone);
            $evaluated = self::evaluateSteadfastRecord($stats);
            Cache::put($cacheKey, $evaluated, now()->addHours(6));

            return $evaluated;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Header chip payload when a draft looks ready for staff review.
     *
     * @return array{
     *     order_id: int,
     *     order_number: string,
     *     phone: string,
     *     area: string,
     *     items: string,
     *     can_confirm: bool,
     *     edit_url: string,
     *     show_url: string
     * }|null
     */
    public function readySummary(?ChannelConversation $conversation): ?array
    {
        $draft = $conversation?->draftOrder;
        if (! $draft || ! $draft->isAiDraft()) {
            return null;
        }

        $draft->loadMissing('items');
        $meta = is_array($draft->ai_parse_meta) ? $draft->ai_parse_meta : [];
        $source = (string) ($meta['source'] ?? 'staff');
        $caught = ($meta['caught_via'] ?? null) === 'intent_gate';
        if (! $caught && in_array($source, ['staff', 'none', ''], true)) {
            return null;
        }

        $phone = trim((string) ($draft->phone ?? ''));
        if ($phone === '' || ! PhoneNumber::isValidBangladeshMobile($phone)) {
            return null;
        }

        $hasCatalogProduct = $draft->items->contains(
            fn ($item): bool => (int) ($item->product_id ?? 0) > 0,
        );
        $hasAddress = filled($draft->address);
        if (! $hasCatalogProduct && ! $hasAddress) {
            return null;
        }

        $itemNames = $draft->items
            ->pluck('name')
            ->filter(fn ($name): bool => filled($name) && $name !== 'Unmatched product (AI draft)')
            ->take(2)
            ->implode(', ');

        $area = trim((string) ($draft->area ?: $draft->city ?: ''));

        return [
            'order_id' => (int) $draft->id,
            'order_number' => (string) $draft->order_number,
            'phone' => $phone,
            'area' => $area,
            'items' => $itemNames,
            'can_confirm' => filled($draft->city) && filled($draft->area),
            'edit_url' => route('admin.orders.edit', $draft),
            'show_url' => route('admin.orders.show', $draft),
            'steadfast_fraud' => is_array($meta['steadfast_fraud'] ?? null) ? $meta['steadfast_fraud'] : null,
        ];
    }

    /**
     * Header chip when auto-draft was skipped because a New or Dispatched order exists.
     *
     * @return array{order_id: int, order_number: string, status: string, label: string, show_url: string}|null
     */
    public function blockedSummary(?ChannelConversation $conversation): ?array
    {
        $stored = $conversation?->draftCatchBlock();
        if ($stored === null) {
            return null;
        }

        $order = Order::query()->find((int) $stored['order_id']);
        if (! $order || ! in_array((string) $order->status, self::BLOCKING_STATUSES, true)) {
            if ($conversation) {
                $this->clearBlock($conversation);
            }

            return null;
        }

        return $this->blockPayload($order);
    }

    /**
     * @return list<string>
     */
    private function inboundPhones(ChannelConversation $conversation): array
    {
        $chunks = [];
        foreach ($this->gate->recentInbound($conversation) as $message) {
            if (! $message instanceof ChannelMessage) {
                continue;
            }
            $body = trim((string) ($message->body ?? ''));
            if ($body !== '') {
                $chunks[] = $body;
            }
        }

        $extracted = PhoneNumber::extractFirstBangladeshMobile(implode("\n", $chunks));

        return $extracted ? [$extracted] : [];
    }

    private function rememberBlock(ChannelConversation $conversation, Order $order): void
    {
        $meta = is_array($conversation->meta) ? $conversation->meta : [];
        $meta[ChannelConversation::META_DRAFT_CATCH_BLOCKED] = $this->blockPayload($order);
        $conversation->forceFill(['meta' => $meta])->save();
    }

    private function clearBlock(ChannelConversation $conversation): void
    {
        $meta = is_array($conversation->meta) ? $conversation->meta : [];
        if (! array_key_exists(ChannelConversation::META_DRAFT_CATCH_BLOCKED, $meta)) {
            return;
        }

        unset($meta[ChannelConversation::META_DRAFT_CATCH_BLOCKED]);
        $conversation->forceFill(['meta' => $meta === [] ? null : $meta])->save();
    }

    /**
     * @return array{order_id: int, order_number: string, status: string, label: string, show_url: string}
     */
    private function blockPayload(Order $order): array
    {
        $status = (string) $order->status;

        return [
            'order_id' => (int) $order->id,
            'order_number' => (string) $order->order_number,
            'status' => $status,
            'label' => $status === 'dispatched' ? 'Dispatched' : 'New',
            'show_url' => route('admin.orders.show', $order),
        ];
    }

    private function hasRecentInboundPhone(ChannelConversation $conversation): bool
    {
        $cutoff = now()->subHours(2);

        $recent = ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_INBOUND)
            ->where(function ($q) use ($cutoff): void {
                $q->where('sent_at', '>=', $cutoff)
                    ->orWhere(function ($q2) use ($cutoff): void {
                        $q2->whereNull('sent_at')->where('created_at', '>=', $cutoff);
                    });
            })
            ->pluck('body');

        foreach ($recent as $body) {
            $normalized = strtr((string) $body, [
                '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            ]);
            $digits = preg_replace('/[^\d]/', '', $normalized) ?? '';
            if (preg_match('/(?:88)?01[3-9]\d{8}/', $digits) === 1) {
                return true;
            }
        }

        return false;
    }

    private function latestInboundLooksLikeComplaint(ChannelConversation $conversation): bool
    {
        $latest = ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_INBOUND)
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->value('body');

        $text = mb_strtolower(trim((string) $latest), 'UTF-8');
        if ($text === '') {
            return false;
        }

        return (bool) preg_match(
            '/(ছোট\s*হয়েছে|ছোট\s*হয়েছে|বড়\s*হয়েছে|বড়\s*হয়েছে|ভেঙে|ভাঙা|ভাঙ্গা|নষ্ট|ভুল\s*(প্রোডাক্ট|প্রডাক্ট|জিনিস|পাঠিয়েছেন|পাঠিয়েছেন|এসেছে)|পাল্টা|রিটার্ন|এক্সচেঞ্জ|কমপ্লেইন|ছেঁড়া|ছিঁড়ে|রঙ\s*উঠে|রং\s*উঠে|কালো\s*হয়ে|কালো\s*হয়ে|\bdamaged\b|\bbroken\b|\bwrong\b|\breturn\b|\bexchange\b|\brefund\b|too\s*small|too\s*big|doesn\'?t\s*fit)/iu',
            $text
        );
    }
}
