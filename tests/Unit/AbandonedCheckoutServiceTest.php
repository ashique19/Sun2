<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Product;
use App\Services\Storefront\AbandonedCheckoutService;
use App\Services\Storefront\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AbandonedCheckoutServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function captures_and_deduplicates_abandoned_checkout_then_clears_on_completion(): void
    {
        $product = Product::query()->create([
            'name' => 'Silver Jhumka',
            'slug' => 'silver-jhumka',
            'sku' => 'JHM-101',
            'price' => 650,
            'purchase_price' => 300,
            'stock_quantity' => 10,
            'is_published' => true,
        ]);

        $cart = app(CartService::class);
        $cart->add($product->id, 2);

        $service = app(AbandonedCheckoutService::class);

        $first = $service->capture('01788888888', 'Nadia', 'Mirpur, Dhaka', $cart);
        $this->assertNotNull($first);
        $this->assertSame(Order::STATUS_DRAFT, $first->status);
        $this->assertSame(AbandonedCheckoutService::PLACED_VIA, $first->placed_via);
        $this->assertSame(1300.0, (float) $first->total);
        $this->assertCount(1, $first->items);

        // Updating details for the same phone within 24h updates the same draft instead of duplicating.
        $second = $service->capture('+8801788888888', 'Nadia Islam', 'Mirpur 10, Dhaka', $cart);
        $this->assertSame($first->id, $second?->id);
        $this->assertSame('Nadia Islam', $second?->name);
        $this->assertSame(1, Order::query()->where('placed_via', AbandonedCheckoutService::PLACED_VIA)->count());

        // Completing checkout clears the abandoned draft.
        $service->clearForPhone('01788888888');
        $this->assertSame(0, Order::query()->where('placed_via', AbandonedCheckoutService::PLACED_VIA)->count());
    }
}
