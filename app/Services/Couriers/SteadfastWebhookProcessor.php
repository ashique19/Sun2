<?php

namespace App\Services\Couriers;

use App\Models\Courier;
use App\Models\CourierData;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\Admin\AdminAttentionService;
use App\Services\Admin\OrderDeliveryReturnService;
use App\Services\Admin\OrderStatusService;
use App\Services\Admin\ReturnHubArrivalService;
use App\Services\Channels\CourierHoldFollowUpService;
use App\Services\Orders\OrderCourierChargeSync;
use App\Services\Orders\OrderDeliverySettlement;
use App\Services\Orders\OrderPaymentSync;
use App\Services\Reseller\ResellerCommissionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SteadfastWebhookProcessor
{
    public function __construct(
        private readonly OrderStatusService $orderStatus,
        private readonly ResellerCommissionService $resellerCommissions,
        private readonly OrderCourierChargeSync $courierChargeSync,
        private readonly OrderDeliverySettlement $deliverySettlement,
        private readonly OrderPaymentSync $paymentSync,
        private readonly AdminAttentionService $adminAttention,
        private readonly ReturnHubArrivalService $returnHubArrival,
        private readonly OrderDeliveryReturnService $deliveryReturns,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): ?Order
    {
        $payload = SteadfastWebhookPayload::normalize($payload);
        $notificationType = (string) ($payload['notification_type'] ?? SteadfastWebhookPayload::TYPE_TRACKING_UPDATE);
        $order = $this->findOrder($payload);

        if (! $order) {
            Log::warning('Steadfast webhook: order not found.', [
                'invoice' => $payload['invoice'] ?? null,
                'tracking_id' => $payload['tracking_id'] ?? $payload['tracking_code'] ?? null,
                'consignment_id' => $payload['consignment_id'] ?? null,
                'notification_type' => $notificationType,
            ]);

            return null;
        }

        $courierId = Courier::query()->where('slug', 'steadfast')->value('id');

        DB::transaction(function () use ($order, $payload, $notificationType, $courierId) {
            // Serialize concurrent webhook/admin settles on the same order.
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $courierData = CourierData::query()->create([
                'order_id' => $order->id,
                'courier_id' => $courierId,
                'api_data' => $payload,
                'created_at' => now(),
            ]);

            $tracker = $payload['tracking_id'] ?? $payload['tracking_code'] ?? null;
            if ($tracker && ! $order->courier_tracker) {
                $order->update([
                    'courier_tracker' => (string) $tracker,
                    'courier_id' => $order->courier_id ?? $courierId,
                ]);
                $order->refresh();
            }

            if ($this->appliesStatusChange($payload)) {
                $mappedPreview = $notificationType === 'delivery_status'
                    ? $this->mapDeliveryStatus(strtolower((string) ($payload['status'] ?? '')))
                    : null;
                $chargePhase = match ($mappedPreview) {
                    'cancelled', 'returned' => 'cancelled',
                    'delivered' => 'delivered',
                    default => $notificationType === 'delivery_status' ? 'delivered' : 'tracking',
                };

                $this->courierChargeSync->sync(
                    order: $order,
                    fee: $this->courierChargeSync->parseFeeFromPayload($payload),
                    actor: null,
                    phase: $chargePhase,
                    meta: ['source' => 'steadfast_webhook'],
                    courierDataId: (int) $courierData->id,
                );

                if ($notificationType === 'delivery_status') {
                    $this->handleDeliveryStatus($order, $payload);
                } elseif ($notificationType === 'tracking_update') {
                    $this->handleTrackingUpdate($order, $payload);
                }
            } else {
                $label = (string) ($payload['original_notification_type'] ?? $notificationType);
                $message = SteadfastWebhookPayload::trackingMessage($payload);
                if ($message === '') {
                    $message = 'Steadfast '.$label;
                }
                $this->recordHistory($order, $order->status, $message);
            }

            $message = SteadfastWebhookPayload::trackingMessage($payload);
            $this->returnHubArrival->observeMessage(
                $order->fresh(),
                $message,
                $payload['updated_at'] ?? null,
                $payload,
            );
        });

        return $order;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleDeliveryStatus(Order $order, array $payload): void
    {
        $steadfastStatus = strtolower((string) ($payload['status'] ?? ''));
        $mappedStatus = $this->mapDeliveryStatus($steadfastStatus);
        $message = SteadfastWebhookPayload::trackingMessage($payload);
        if ($message === '') {
            $message = 'Steadfast delivery status: '.$steadfastStatus;
        }

        if ($mappedStatus === null) {
            $this->recordHistory($order, $order->status, $message);

            return;
        }

        if ($steadfastStatus === 'hold') {
            app(CourierHoldFollowUpService::class)->notifyIfEligible($order);
        }

        $extra = [];

        if ($tracker = ($payload['tracking_id'] ?? $payload['tracking_code'] ?? null)) {
            $extra['courier_tracker'] = (string) $tracker;
        }

        if ($mappedStatus === 'dispatched' && ! $order->dispatch_date) {
            $extra['dispatch_date'] = $this->parseTimestamp($payload['updated_at'] ?? null) ?? now();
        }

        if (in_array($mappedStatus, ['cancelled', 'returned'], true)) {
            $this->deliveryReturns->settleCourierCancelOrReturn(
                order: $order,
                status: $mappedStatus,
                note: $message,
                changedBy: null,
                applyCourierFeeDebit: true,
                extraAttributes: $extra,
            );

            return;
        }

        // Handle delivery status with COD validation / partial-delivery review.
        if ($mappedStatus === 'delivered') {
            $order->refresh();
            $this->paymentSync->sync($order);
            $order = $order->fresh();
            $expectedAmount = $order->collectableAmount();
            $isPartial = $this->isPartialDeliveryStatus($steadfastStatus);
            $collectedAmount = $this->adminAttention->resolveCollectedAmountFromPayload(
                $payload,
                $expectedAmount,
                $isPartial,
            );
            $needsAttention = $isPartial
                || $collectedAmount === null
                || $this->adminAttention->isCodMismatchSignificant($expectedAmount, $collectedAmount);

            if ($needsAttention) {
                $this->adminAttention->createCodMismatch(
                    order: $order,
                    expectedAmount: $expectedAmount,
                    collectedAmount: $collectedAmount,
                    metadata: [
                        'steadfast_status' => $steadfastStatus,
                        'webhook_payload' => $payload,
                        'reported_status' => $steadfastStatus,
                        'is_partial_delivery' => $isPartial,
                        'collected_amount_missing' => $collectedAmount === null,
                    ],
                );

                $collectedLabel = $collectedAmount === null ? 'not reported' : "৳{$collectedAmount}";
                $mismatchMessage = $isPartial
                    ? "Partial delivery reported ({$steadfastStatus}): Expected COD ৳{$expectedAmount}, collected {$collectedLabel}. Requires admin attention."
                    : "COD mismatch: Expected ৳{$expectedAmount}, collected {$collectedLabel}. Courier reported status: {$steadfastStatus}. Requires admin attention.";
                $this->recordHistory($order, $order->status, $mismatchMessage);

                // Keep order as dispatched — never auto-complete delivery on mismatch/partial/unknown COD.
                return;
            }

            // Full delivery with matching COD — proceed normally.
            // Mark delivery date before recording COD so PaymentSync counts the settlement
            // (courier COD settlements are ignored while the parcel is still "out").
            $deliveredAt = $this->parseTimestamp($payload['updated_at'] ?? null) ?? now();
            $order->forceFill(['actual_delivery_date' => $order->actual_delivery_date ?? $deliveredAt])->save();
            $this->deliverySettlement->recordCollection(
                order: $order->fresh(),
                amount: $collectedAmount,
                actor: null,
                meta: ['source' => 'steadfast_webhook'],
            );
            $extra['actual_delivery_date'] = $deliveredAt;
        }

        if ($mappedStatus === $order->status && empty($extra)) {
            $this->recordHistory($order, $order->status, $message);

            return;
        }

        if ($mappedStatus !== $order->status || ! empty($extra)) {
            $this->orderStatus->update(
                $order,
                $mappedStatus,
                $message,
                null,
                $extra,
            );

            if ($mappedStatus === 'delivered') {
                $this->resellerCommissions->creditOnDelivered($order->fresh(['items']));
            }

            return;
        }

        $this->recordHistory($order, $order->status, $message);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleTrackingUpdate(Order $order, array $payload): void
    {
        $message = SteadfastWebhookPayload::trackingMessage($payload);
        if ($message === '') {
            $message = 'Steadfast tracking update.';
        }

        if (preg_match('/delivered successfully/i', $message) && $order->status !== 'delivered') {
            $order->refresh();
            $this->paymentSync->sync($order);
            $order = $order->fresh();
            $expectedAmount = $order->collectableAmount();
            $collectedAmount = $this->adminAttention->resolveCollectedAmountFromPayload(
                $payload,
                $expectedAmount,
                false,
            );

            if ($collectedAmount === null
                || $this->adminAttention->isCodMismatchSignificant($expectedAmount, $collectedAmount)) {
                $this->adminAttention->createCodMismatch(
                    order: $order,
                    expectedAmount: $expectedAmount,
                    collectedAmount: $collectedAmount,
                    metadata: [
                        'tracking_message' => $message,
                        'webhook_payload' => $payload,
                        'reported_status' => 'tracking_delivered',
                        'source' => 'steadfast_tracking',
                        'collected_amount_missing' => $collectedAmount === null,
                    ],
                );

                $collectedLabel = $collectedAmount === null ? 'not reported' : "৳{$collectedAmount}";
                $this->recordHistory(
                    $order,
                    $order->status,
                    "COD mismatch: Expected ৳{$expectedAmount}, collected {$collectedLabel}. Courier reported delivered via tracking update. Requires admin attention.",
                );

                return;
            }

            $deliveredAt = $this->parseTimestamp($payload['updated_at'] ?? null) ?? now();
            $order->forceFill(['actual_delivery_date' => $order->actual_delivery_date ?? $deliveredAt])->save();
            $this->deliverySettlement->recordCollection(
                order: $order->fresh(),
                amount: $collectedAmount,
                actor: null,
                meta: ['source' => 'steadfast_tracking'],
            );

            $this->orderStatus->update($order->fresh(), 'delivered', $message, null, [
                'actual_delivery_date' => $deliveredAt,
            ]);

            $this->resellerCommissions->creditOnDelivered($order->fresh(['items']));

            return;
        }

        $status = $order->status;
        if (in_array($status, ['new', 'confirmed'], true)) {
            $status = 'dispatched';
            $this->orderStatus->update($order, $status, $message, null, [
                'dispatch_date' => $order->dispatch_date ?? ($this->parseTimestamp($payload['updated_at'] ?? null) ?? now()),
            ]);

            return;
        }

        $this->recordHistory($order, $order->status, $message);
    }

    /**
     * Unknown notification_type values are remapped for storage, but must not
     * change order status. cancel_request in particular must never auto-cancel.
     *
     * @param  array<string, mixed>  $payload
     */
    private function appliesStatusChange(array $payload): bool
    {
        $original = strtolower(trim((string) ($payload['original_notification_type'] ?? '')));

        return $original === '';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function findOrder(array $payload): ?Order
    {
        foreach ($this->lookupCandidates($payload) as $candidate) {
            $order = Order::query()
                ->where(function ($query) use ($candidate) {
                    $query->where('order_number', $candidate)
                        ->orWhere('courier_tracker', $candidate)
                        ->orWhere('courier_consignment_id', $candidate);
                })
                ->first();
            if ($order) {
                return $order;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function lookupCandidates(array $payload): array
    {
        $candidates = [];

        foreach (['invoice', 'tracking_id', 'tracking_code', 'consignment_id'] as $key) {
            if (! array_key_exists($key, $payload) || $payload[$key] === null || $payload[$key] === '') {
                continue;
            }

            $candidate = trim((string) $payload[$key]);
            if ($candidate === '') {
                continue;
            }

            $candidates[] = $candidate;
        }

        return array_values(array_unique($candidates));
    }

    private function mapDeliveryStatus(string $steadfastStatus): ?string
    {
        return match ($steadfastStatus) {
            'delivered',
            'delivered_approval_pending',
            'partial_delivered',
            'partial_delivered_approval_pending' => 'delivered',
            'cancelled', 'cancelled_approval_pending' => 'cancelled',
            'returned', 'cancel and return' => 'returned',
            'pending', 'in_review', 'hold', 'in transit', 'in_transit', 'processing' => 'dispatched',
            default => null,
        };
    }

    private function isPartialDeliveryStatus(string $steadfastStatus): bool
    {
        return in_array($steadfastStatus, [
            'partial_delivered',
            'partial_delivered_approval_pending',
        ], true);
    }

    private function recordHistory(Order $order, string $status, string $note): void
    {
        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'status' => $status,
            'note' => $note,
            'changed_by' => null,
            'created_at' => now(),
        ]);
    }

    private function parseTimestamp(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
