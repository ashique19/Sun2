<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\Admin\CustomerOrderRiskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CustomerOrderRiskServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(array $overrides): Order
    {
        return Order::query()->create(array_merge([
            'order_number' => 'ORD-'.fake()->unique()->numberBetween(10000, 99999),
            'name' => 'Customer',
            'phone' => '01711111111',
            'address' => 'Dhaka',
            'status' => 'new',
            'subtotal' => 500,
            'total' => 500,
            'placed_at' => now(),
        ], $overrides));
    }

    #[Test]
    public function classifies_high_return_caution_and_repeat_customers_across_phone_formats(): void
    {
        // High-return customer: 1 prior cancelled order under +880 format
        $this->makeOrder(['phone' => '+8801711111111', 'status' => 'cancelled']);
        $newHighRisk = $this->makeOrder(['phone' => '01711111111', 'status' => 'new']);

        // Caution customer: 2 delivered + 1 returned
        $this->makeOrder(['phone' => '01722222222', 'status' => 'delivered']);
        $this->makeOrder(['phone' => '01722222222', 'status' => 'delivered']);
        $this->makeOrder(['phone' => '01722222222', 'status' => 'returned']);
        $newCaution = $this->makeOrder(['phone' => '01722222222', 'status' => 'new']);

        // Repeat customer: 2 delivered, 0 returns
        $this->makeOrder(['phone' => '01733333333', 'status' => 'delivered']);
        $this->makeOrder(['phone' => '01733333333', 'status' => 'delivered']);
        $newRepeat = $this->makeOrder(['phone' => '01733333333', 'status' => 'new']);

        // First-time customer
        $newFirst = $this->makeOrder(['phone' => '01744444444', 'status' => 'new']);

        $summary = app(CustomerOrderRiskService::class)->summarizeForOrders([
            $newHighRisk,
            $newCaution,
            $newRepeat,
            $newFirst,
        ]);

        $this->assertSame('high_risk', $summary[$newHighRisk->id]['level']);
        $this->assertSame('caution', $summary[$newCaution->id]['level']);
        $this->assertSame('repeat', $summary[$newRepeat->id]['level']);
        $this->assertArrayNotHasKey($newFirst->id, $summary);
    }
}
