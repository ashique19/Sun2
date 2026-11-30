<?php

namespace App\Enums;

enum InboxIntent: string
{
    case Price = 'price';
    case Delivery = 'delivery';
    case Order = 'order';
    case Negotiate = 'negotiate';
    case Greeting = 'greeting';
    case ColorGuarantee = 'color_guarantee';

    /**
     * Human-readable label for the detected intent.
     */
    public function label(): string
    {
        return match ($this) {
            self::Price => 'দামের তথ্য (Price Query)',
            self::Delivery => 'ডেলিভারি চার্জ (Delivery Charge)',
            self::Order => 'অর্ডার প্রসেস (Order Process)',
            self::Negotiate => 'দরদাম (Negotiation)',
            self::Greeting => 'অভিবাদন (Greeting)',
            self::ColorGuarantee => 'কালার গ্যারান্টি (Color Guarantee)',
        };
    }

    /**
     * List all intent string values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
