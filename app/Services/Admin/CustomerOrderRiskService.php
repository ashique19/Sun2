<?php

namespace App\Services\Admin;

use App\Models\Order;
use Illuminate\Support\Collection;

/**
 * Computes prior delivery/return history per phone number for a batch of orders
 * in a single query so staff can spot high-return or loyal repeat customers before dispatch.
 */
class CustomerOrderRiskService
{
    /**
     * @param  iterable<int, Order>  $orders
     * @return array<int, array{level: string, label: string, delivered: int, returned: int}>
     */
    public function summarizeForOrders(iterable $orders): array
    {
        $orderList = $orders instanceof Collection ? $orders : collect($orders);
        if ($orderList->isEmpty()) {
            return [];
        }

        $phoneKeyByOrderId = [];
        $exactPhones = [];

        foreach ($orderList as $order) {
            $raw = trim((string) ($order->phone ?? ''));
            $key = $this->phoneKey($raw);
            if ($key === '') {
                continue;
            }
            $phoneKeyByOrderId[(int) $order->id] = $key;
            $exactPhones[$raw] = true;
            $exactPhones['0'.$key] = true;
            $exactPhones['880'.$key] = true;
            $exactPhones['+880'.$key] = true;
        }

        if ($phoneKeyByOrderId === []) {
            return [];
        }

        $historyRows = Order::query()
            ->where('status', '!=', Order::STATUS_DRAFT)
            ->whereIn('phone', array_keys($exactPhones))
            ->get(['id', 'phone', 'status', 'has_return']);

        $byPhone = [];
        foreach ($historyRows as $row) {
            $key = $this->phoneKey((string) ($row->phone ?? ''));
            if ($key === '') {
                continue;
            }
            $byPhone[$key][] = $row;
        }

        $summaries = [];
        foreach ($phoneKeyByOrderId as $orderId => $key) {
            $delivered = 0;
            $returned = 0;

            foreach ($byPhone[$key] ?? [] as $row) {
                if ((int) $row->id === $orderId) {
                    continue;
                }

                $isReturned = in_array($row->status, ['cancelled', 'returned'], true)
                    || (bool) $row->has_return;

                if ($isReturned) {
                    $returned++;
                } elseif ($row->status === 'delivered') {
                    $delivered++;
                }
            }

            if ($returned >= 1 && ($delivered === 0 || $returned >= $delivered)) {
                $summaries[$orderId] = [
                    'level' => 'high_risk',
                    'label' => $delivered > 0
                        ? "High Return ({$returned}R/{$delivered}D)"
                        : "High Return ({$returned}R)",
                    'delivered' => $delivered,
                    'returned' => $returned,
                ];
            } elseif ($returned >= 1) {
                $summaries[$orderId] = [
                    'level' => 'caution',
                    'label' => "Past Return ({$returned}R/{$delivered}D)",
                    'delivered' => $delivered,
                    'returned' => $returned,
                ];
            } elseif ($delivered >= 2) {
                $summaries[$orderId] = [
                    'level' => 'repeat',
                    'label' => "Repeat ({$delivered}D)",
                    'delivered' => $delivered,
                    'returned' => 0,
                ];
            }
        }

        return $summaries;
    }

    private function phoneKey(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 10) {
            return '';
        }

        return substr($digits, -10);
    }
}
