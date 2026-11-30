<?php

namespace Tests\Unit;

use App\Enums\OrderPlacedVia;
use App\Enums\OrderStatus;
use App\Models\Order;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrderStatusEnumTest extends TestCase
{
    #[Test]
    public function enum_cases_match_order_constants(): void
    {
        $this->assertSame(Order::STATUS_DRAFT, OrderStatus::Draft->value);
        $this->assertSame(Order::STATUS_NEW, OrderStatus::Placed->value);
        $this->assertSame('new', OrderStatus::Placed->value);
        $this->assertSame('draft', OrderStatus::Draft->value);
        $this->assertSame('confirmed', OrderStatus::Confirmed->value);
        $this->assertSame('dispatched', OrderStatus::Dispatched->value);
        $this->assertSame('delivered', OrderStatus::Delivered->value);
        $this->assertSame('returned', OrderStatus::Returned->value);
        $this->assertSame('cancelled', OrderStatus::Cancelled->value);
    }

    #[Test]
    public function order_model_helper_returns_enum(): void
    {
        $order = new Order(['status' => 'new', 'placed_via' => 'storefront']);

        $this->assertSame(OrderStatus::Placed, $order->statusEnum());
        $this->assertSame(OrderPlacedVia::Storefront, $order->placedViaEnum());
        $this->assertTrue($order->statusEnum()->isCustomerActive());
        $this->assertFalse($order->statusEnum()->isPostDispatch());
        $this->assertTrue($order->statusEnum()->canSendToCourierApi());
    }

    #[Test]
    public function order_placed_via_enum_matches_options(): void
    {
        $this->assertSame(Order::PLACED_VIA_STOREFRONT, OrderPlacedVia::Storefront->value);
        $this->assertSame(Order::PLACED_VIA_ADMIN, OrderPlacedVia::Admin->value);
        $this->assertSame(Order::PLACED_VIA_RESELLER, OrderPlacedVia::Reseller->value);
        $this->assertSame(Order::PLACED_VIA_MESSENGER, OrderPlacedVia::Messenger->value);
        $this->assertSame(Order::PLACED_VIA_WHATSAPP, OrderPlacedVia::WhatsApp->value);
    }
}
