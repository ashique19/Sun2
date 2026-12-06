<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Marketing\MetaConversionsApiService;

class OrderMetaConversionsObserver
{
    public function __construct(
        private readonly MetaConversionsApiService $capi,
    ) {}

    public function created(Order $order): void
    {
        if ($order->status === Order::STATUS_DRAFT || (float) $order->total <= 0) {
            return;
        }

        $this->dispatchPurchase($order);
    }

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        $previous = (string) $order->getOriginal('status');
        if ($previous === Order::STATUS_DRAFT && $order->status !== Order::STATUS_DRAFT && (float) $order->total > 0) {
            $this->dispatchPurchase($order);
        }
    }

    private function dispatchPurchase(Order $order): void
    {
        if (! $this->capi->isConfigured()) {
            return;
        }

        $isWeb = ! app()->runningInConsole() && $order->placed_via === Order::PLACED_VIA_STOREFRONT;

        $this->capi->sendPurchase(
            order: $order,
            sourceUrl: $isWeb ? request()->fullUrl() : url('/'),
            clientIp: $isWeb ? request()->ip() : null,
            userAgent: $isWeb ? request()->userAgent() : null,
            fbp: $isWeb ? request()->cookie('_fbp') : null,
            fbc: $isWeb ? request()->cookie('_fbc') : null,
        );
    }
}
