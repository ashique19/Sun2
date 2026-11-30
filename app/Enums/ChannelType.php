<?php

namespace App\Enums;

enum ChannelType: string
{
    case Messenger = 'messenger';
    case WhatsApp = 'whatsapp';

    /**
     * Human-readable label for UI display.
     */
    public function label(): string
    {
        return match ($this) {
            self::Messenger => 'ফেসবুক মেসেঞ্জার (Messenger)',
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
