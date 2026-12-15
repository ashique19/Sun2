<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminOrders;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminDispatchedBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_dispatched_orders_breakdown_shows_date_and_category_totals(): void
    {
        $admin = $this->adminUser();

        $necklaceCat = Category::query()->create([
            'name' => 'Necklace',
            'slug' => 'necklace',
            'is_homepage' => true,
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $necklaceCat->id,
            'name' => 'Silver Necklace',
            'slug' => 'silver-necklace',
            'price' => 1000,
            'purchase_price' => 400,
            'stock_quantity' => 10,
            'is_published' => true,
        ]);

        $order = Order::query()->create([
            'order_number' => 'ORD-DISP-1',
            'name' => 'Customer One',
            'phone' => '01711112222',
            'address' => 'Dhaka',
            'status' => 'dispatched',
            'dispatch_date' => '2026-12-14 15:00:00',
            'subtotal' => 2000,
            'delivery_charge' => 80,
            'total' => 2080,
            'placed_at' => '2026-12-13 10:00:00',
        ]);

        OrderProduct::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 2,
            'price' => 1000,
            'line_total' => 2000,
        ]);

        Livewire::actingAs($admin)
            ->test(AdminOrders::class, ['segment' => 'dispatched'])
            ->assertSeeHtml('aria-label="Dispatch breakdown"')
            ->assertDontSee('Dispatch Date & Category Breakdown')
            ->call('toggleDispatchBreakdown')
            ->assertSee('Dispatch Date & Category Breakdown')
            ->assertSee('14 Dec')
            ->assertSee('Necklace')
            ->assertSee('2,000');
    }

    public function test_new_orders_segment_does_not_show_dispatch_breakdown_button(): void
    {
        $admin = $this->adminUser();

        Livewire::actingAs($admin)
            ->test(AdminOrders::class, ['segment' => 'new'])
            ->assertDontSeeHtml('aria-label="Dispatch breakdown"');
    }
}
