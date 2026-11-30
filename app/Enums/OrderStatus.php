<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Draft = 'draft';
    case Placed = 'new';
    case Confirmed = 'confirmed';
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    /**
     * Human-readable Bengali / localized label for UI presentation.
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'ড্রাফট (Draft)',
            self::Placed => 'নতুন অর্ডার (New)',
            self::Confirmed => 'নিশ্চিত (Confirmed)',
            self::Dispatched => 'কুরিয়ারে প্রেরিত (Dispatched)',
            self::Delivered => 'ডেলিভার্ড (Delivered)',
            self::Returned => 'রিটার্ন (Returned)',
            self::Cancelled => 'বাতিল (Cancelled)',
        };
    }

    /**
     * Tailwind badge class corresponding to order status.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-neutral-100 text-neutral-700 border-neutral-300',
            self::Placed => 'bg-amber-50 text-amber-800 border-amber-300',
            self::Confirmed => 'bg-blue-50 text-blue-800 border-blue-300',
            self::Dispatched => 'bg-indigo-50 text-indigo-800 border-indigo-300',
            self::Delivered => 'bg-emerald-50 text-emerald-800 border-emerald-300',
            self::Returned => 'bg-rose-50 text-rose-800 border-rose-300',
            self::Cancelled => 'bg-neutral-200 text-neutral-600 border-neutral-400',
        };
    }

    /**
     * Customer active statuses where order is in progress.
     */
    public function isCustomerActive(): bool
    {
        return in_array($this, [self::Placed, self::Confirmed, self::Dispatched], true);
    }

    /**
     * Statuses with courier tracking information.
     */
    public function isCustomerTracking(): bool
    {
        return in_array($this, [self::Dispatched, self::Delivered, self::Returned], true);
    }

    /**
     * Statuses reached post dispatch.
     */
    public function isPostDispatch(): bool
    {
        return in_array($this, [self::Dispatched, self::Delivered, self::Returned, self::Cancelled], true);
    }

    /**
     * Statuses that can be submitted or re-submitted to a courier API.
     */
    public function canSendToCourierApi(): bool
    {
        return in_array($this, [self::Placed, self::Confirmed, self::Dispatched], true);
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
