<?php

namespace App\Services\Marketing;

use App\Models\Order;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MetaConversionsApiService
{
    public function isConfigured(): bool
    {
        return filled(config('services.meta.pixel_id'))
            && filled(config('services.meta.capi_access_token'));
    }

    /**
     * Send a server-side Purchase event to Meta Conversions API (CAPI).
     * Deduplicated with browser Meta Pixel via event_id = "order-{id}".
     */
    public function sendPurchase(
        Order $order,
        ?string $sourceUrl = null,
        ?string $clientIp = null,
        ?string $userAgent = null,
        ?string $fbp = null,
        ?string $fbc = null,
    ): bool {
        if (! $this->isConfigured()) {
            return false;
        }

        if ($order->status === Order::STATUS_DRAFT || (float) $order->total <= 0) {
            return false;
        }

        $dedupeKey = 'meta_capi_purchase_sent:'.$order->id;
        if (! Cache::add($dedupeKey, true, now()->addDays(7))) {
            return false;
        }

        $pixelId = trim((string) config('services.meta.pixel_id'));
        $accessToken = trim((string) config('services.meta.capi_access_token'));
        $version = trim((string) config('services.meta.capi_api_version', 'v21.0')) ?: 'v21.0';

        $order->loadMissing('items');

        $payload = [
            'data' => [[
                'event_name' => 'Purchase',
                'event_time' => $order->placed_at?->getTimestamp() ?? time(),
                'event_id' => 'order-'.$order->id,
                'action_source' => $this->actionSourceFor($order),
                'event_source_url' => $sourceUrl ?: url('/'),
                'user_data' => $this->buildUserData($order, $clientIp, $userAgent, $fbp, $fbc),
                'custom_data' => [
                    'currency' => 'BDT',
                    'value' => round((float) $order->total, 2),
                    'order_id' => (string) $order->order_number,
                    'content_type' => 'product',
                    'content_ids' => $order->items
                        ->pluck('product_id')
                        ->filter()
                        ->map(static fn ($id): string => (string) $id)
                        ->values()
                        ->all(),
                    'num_items' => max(1, (int) $order->items->sum('quantity')),
                ],
            ]],
        ];

        $testCode = trim((string) config('services.meta.capi_test_event_code', ''));
        if ($testCode !== '') {
            $payload['test_event_code'] = $testCode;
        }

        try {
            $response = Http::timeout(8)
                ->asJson()
                ->post("https://graph.facebook.com/{$version}/{$pixelId}/events?access_token=".urlencode($accessToken), $payload);

            if (! $response->successful()) {
                Cache::forget($dedupeKey);
                Log::warning('Meta CAPI Purchase event failed.', [
                    'order_id' => $order->id,
                    'status' => $response->status(),
                    'body' => mb_substr($response->body(), 0, 500),
                ]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Cache::forget($dedupeKey);
            Log::warning('Meta CAPI Purchase event exception.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildUserData(
        Order $order,
        ?string $clientIp,
        ?string $userAgent,
        ?string $fbp,
        ?string $fbc,
    ): array {
        $userData = [
            'country' => [$this->sha256('bd')],
        ];

        $phone = $this->normalizePhoneForMeta((string) ($order->phone ?? ''));
        if ($phone !== '') {
            $userData['ph'] = [$this->sha256($phone)];
        }

        $email = strtolower(trim((string) ($order->email ?? '')));
        if ($email !== '') {
            $userData['em'] = [$this->sha256($email)];
        }

        $nameParts = preg_split('/\s+/u', trim((string) ($order->name ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($nameParts !== []) {
            $userData['fn'] = [$this->sha256(mb_strtolower($nameParts[0]))];
            if (count($nameParts) > 1) {
                $userData['ln'] = [$this->sha256(mb_strtolower((string) end($nameParts)))];
            }
        }

        $city = strtolower(preg_replace('/[^a-z0-9]+/i', '', (string) ($order->city ?? '')) ?? '');
        if ($city !== '') {
            $userData['ct'] = [$this->sha256($city)];
        }

        if (filled($clientIp)) {
            $userData['client_ip_address'] = $clientIp;
        }

        if (filled($userAgent)) {
            $userData['client_user_agent'] = $userAgent;
        }

        if (filled($fbp)) {
            $userData['fbp'] = $fbp;
        }

        if (filled($fbc)) {
            $userData['fbc'] = $fbc;
        }

        return $userData;
    }

    private function actionSourceFor(Order $order): string
    {
        return match ($order->placed_via) {
            Order::PLACED_VIA_STOREFRONT => 'website',
            Order::PLACED_VIA_MESSENGER => 'chat',
            default => 'other',
        };
    }

    private function normalizePhoneForMeta(string $raw): string
    {
        $bd = PhoneNumber::extractFirstBangladeshMobile($raw);
        if ($bd !== null) {
            // Convert 01XXXXXXXXX -> 8801XXXXXXXXX (digits only, E.164 without +)
            return '88'.$bd;
        }

        return preg_replace('/\D+/', '', $raw) ?? '';
    }

    private function sha256(string $value): string
    {
        return hash('sha256', trim($value));
    }
}
