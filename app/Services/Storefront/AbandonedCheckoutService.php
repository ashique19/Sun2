<?php

namespace App\Services\Storefront;

use App\Models\Order;
use App\Models\OrderProduct;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Captures incomplete storefront checkouts as draft orders once a valid BD phone
 * is entered, and clears them automatically when the customer completes checkout.
 */
class AbandonedCheckoutService
{
    public const PLACED_VIA = 'abandoned_checkout';

    public function capture(
        string $phone,
        string $name,
        string $address,
        CartService $cart,
    ): ?Order {
        $normalized = PhoneNumber::normalize($phone);
        if ($normalized === null) {
            return null;
        }

        $lines = $cart->lines();
        if ($lines->isEmpty()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($normalized, $name, $address, $lines): Order {
                $existing = Order::query()
                    ->where('status', Order::STATUS_DRAFT)
                    ->where('placed_via', self::PLACED_VIA)
                    ->where('phone', $normalized)
                    ->where('created_at', '>=', now()->subHours(24))
                    ->latest('id')
                    ->first();

                $subtotal = (float) $lines->sum(fn (array $line): float => (float) $line['product']->price * (int) $line['quantity']);

                $attributes = [
                    'name' => trim($name) !== '' ? trim($name) : 'Checkout Lead',
                    'phone' => $normalized,
                    'address' => trim($address) !== '' ? trim($address) : 'Incomplete checkout',
                    'subtotal' => $subtotal,
                    'total' => $subtotal,
                    'status' => Order::STATUS_DRAFT,
                    'placed_via' => self::PLACED_VIA,
                ];

                if ($existing) {
                    $existing->update($attributes);
                    $order = $existing;
                    $order->items()->delete();
                } else {
                    $order = Order::query()->create(array_merge($attributes, [
                        'order_number' => 'ABD-'.strtoupper(substr(md5($normalized.microtime(true)), 0, 8)),
                        'placed_at' => now(),
                    ]));
                }

                foreach ($lines as $line) {
                    $product = $line['product'];
                    $qty = max(1, (int) $line['quantity']);
                    $price = (float) $product->price;

                    OrderProduct::query()->create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'quantity' => $qty,
                        'price' => $price,
                        'purchase_price' => (float) ($product->purchase_price ?? 0),
                        'unit_cost' => $product->unit_cost,
                        'line_total' => $price * $qty,
                    ]);
                }

                return $order->fresh(['items']);
            });
        } catch (Throwable) {
            return null;
        }
    }

    public function clearForPhone(string $phone): void
    {
        $normalized = PhoneNumber::normalize($phone);
        if ($normalized === null) {
            return;
        }

        try {
            Order::query()
                ->where('status', Order::STATUS_DRAFT)
                ->where('placed_via', self::PLACED_VIA)
                ->where('phone', $normalized)
                ->delete();
        } catch (Throwable) {
            // Never block order placement.
        }
    }
}
