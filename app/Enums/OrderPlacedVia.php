<?php

namespace App\Enums;

enum OrderPlacedVia: string
{
    case Storefront = 'storefront';
    case Admin = 'admin';
    case Reseller = 'reseller';
    case Messenger = 'messenger';
    case WhatsApp = 'whatsapp';

    /**
     * Human-readable label for UI display.
     */
    public function label(): string
    {
        return match ($this) {
            self::Storefront => 'স্টোরফ্রন্ট (Storefront)',
            self::Admin => 'এডমিন (Admin)',
            self::Reseller => 'রিসেলার (Reseller)',
            self::Messenger => 'মেসেঞ্জার (Messenger)',
            self::WhatsApp => 'হোয়াটসঅ্যাপ (WhatsApp)',
        };
    }

    /**
     * List all database string values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
