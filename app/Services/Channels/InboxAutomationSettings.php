<?php

namespace App\Services\Channels;

use App\Models\ChannelMessage;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class InboxAutomationSettings
{
    public const SETTING_KEY = 'channels.inbox.automations';

    public const PHOTO_REQUEST = 'photo_request';

    public const PRICED_IMAGE = 'priced_image';

    public const LOW_MATCH_WAIT = 'low_match_wait';

    public const HI_REPLY = 'hi_reply';

    public const COLOR_GUARANTEE = 'color_guarantee';

    public const DELIVERY_CHARGE = 'delivery_charge';

    public const LOCATION = 'location';

    public const ADVANCE = 'advance';

    public const PRICE_NEGOTIATE = 'price_negotiate';

    public const ORDER_PROCESS = 'order_process';

    public const GEMINI_CROSSCHECK = 'gemini_crosscheck';

    /**
     * @var list<string>
     */
    public const KEYS = [
        self::PHOTO_REQUEST,
        self::PRICED_IMAGE,
        self::LOW_MATCH_WAIT,
        self::HI_REPLY,
        self::COLOR_GUARANTEE,
        self::DELIVERY_CHARGE,
        self::LOCATION,
        self::ADVANCE,
        self::PRICE_NEGOTIATE,
        self::ORDER_PROCESS,
        self::GEMINI_CROSSCHECK,
    ];

    /**
     * @return array{photo_request: bool, priced_image: bool, low_match_wait: bool, hi_reply: bool, color_guarantee: bool, delivery_charge: bool, location: bool, advance: bool, price_negotiate: bool, order_process: bool}
     */
    public function all(): array
    {
        $defaults = $this->defaults();
        $stored = Setting::getValue(self::SETTING_KEY);
        if (! is_string($stored) || $stored === '') {
            return $defaults;
        }

        $decoded = json_decode($stored, true);
        if (! is_array($decoded)) {
            return $defaults;
        }

        $out = $defaults;
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $decoded)) {
                $out[$key] = (bool) $decoded[$key];
            }
        }

        return $out;
    }

    public function enabled(string $key): bool
    {
        return (bool) ($this->all()[$key] ?? false);
    }

    /**
     * True when this outbound was sent by any inbox automation.
     */
    public static function isAutomatedOutbound(ChannelMessage $row): bool
    {
        $payload = is_array($row->raw_payload) ? $row->raw_payload : [];
        foreach ($payload as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'auto_') && $value) {
                return true;
            }
        }

        return false;
    }

    public function anyEnabled(): bool
    {
        return in_array(true, $this->all(), true);
    }

    /**
     * @param  array<string, mixed>  $flags
     * @return array{photo_request: bool, priced_image: bool, low_match_wait: bool, hi_reply: bool, color_guarantee: bool, delivery_charge: bool, location: bool, advance: bool, price_negotiate: bool, order_process: bool}
     */
    public function save(array $flags): array
    {
        $normalized = $this->defaults();
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $flags)) {
                $normalized[$key] = (bool) $flags[$key];
            }
        }

        Setting::putValue(
            self::SETTING_KEY,
            json_encode($normalized, JSON_UNESCAPED_UNICODE),
            'channels',
        );

        return $normalized;
    }

    /**
     * @return array{photo_request: bool, priced_image: bool, low_match_wait: bool, hi_reply: bool, color_guarantee: bool, delivery_charge: bool, location: bool, advance: bool, price_negotiate: bool, order_process: bool}
     */
    public function defaults(): array
    {
        return [
            self::PHOTO_REQUEST => (bool) config('channels.inbox.auto_photo_request', true),
            self::PRICED_IMAGE => (bool) config('channels.inbox.auto_priced_image', false),
            self::LOW_MATCH_WAIT => (bool) config('channels.inbox.auto_low_match_wait', false),
            self::HI_REPLY => (bool) config('channels.inbox.auto_hi_reply', true),
            self::COLOR_GUARANTEE => (bool) config('channels.inbox.auto_color_guarantee', true),
            self::DELIVERY_CHARGE => (bool) config('channels.inbox.auto_delivery_charge', true),
            self::LOCATION => (bool) config('channels.inbox.auto_location', true),
            self::ADVANCE => (bool) config('channels.inbox.auto_advance', true),
            self::PRICE_NEGOTIATE => (bool) config('channels.inbox.auto_price_negotiate', true),
            self::ORDER_PROCESS => (bool) config('channels.inbox.auto_order_process', true),
            self::GEMINI_CROSSCHECK => (bool) config('channels.inbox.gemini_crosscheck', false),
        ];
    }

    public function forgetCache(): void
    {
        Cache::forget('setting:'.self::SETTING_KEY);
    }
}
