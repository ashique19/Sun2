<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminOrderForm;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminOrderFormRevertStatusTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_delivered_order_can_be_reverted_to_dispatched(): void
    {
        $admin = $this->adminUser();
        $order = Order::query()->create([
            'order_number' => 'ORD-27884',
            'name' => 'Test Customer',
            'phone' => '01711112222',
            'address' => 'Dhaka',
            'status' => 'delivered',
            'dispatch_date' => now()->subDays(2),
            'actual_delivery_date' => now(),
            'subtotal' => 1000,
            'delivery_charge' => 80,
            'total' => 1080,
            'placed_at' => now()->subDays(3),
        ]);

        Livewire::actingAs($admin)
            ->test(AdminOrderForm::class, ['order' => $order])
            ->assertSee('Revert to Dispatched')
            ->call('revertToDispatched')
            ->assertDontSee('Revert to Dispatched');

        $fresh = $order->fresh();
        $this->assertSame('dispatched', $fresh->status);
        $this->assertNull($fresh->actual_delivery_date);
        $this->assertNotNull($fresh->dispatch_date);
    }

    public function test_cancelled_order_can_be_reverted_to_dispatched(): void
    {
        $admin = $this->adminUser();
        $order = Order::query()->create([
            'order_number' => 'ORD-27885',
            'name' => 'Test Customer 2',
            'phone' => '01711113333',
            'address' => 'Dhaka',
            'status' => 'cancelled',
            'subtotal' => 500,
            'delivery_charge' => 80,
            'total' => 580,
            'placed_at' => now()->subDay(),
        ]);

        Livewire::actingAs($admin)
            ->test(AdminOrderForm::class, ['order' => $order])
            ->assertSee('Revert to Dispatched')
            ->call('revertToDispatched');

        $fresh = $order->fresh();
        $this->assertSame('dispatched', $fresh->status);
        $this->assertNotNull($fresh->dispatch_date);
    }

    public function test_dispatched_order_does_not_show_revert_button(): void
    {
        $admin = $this->adminUser();
        $order = Order::query()->create([
            'order_number' => 'ORD-27886',
            'name' => 'Test Customer 3',
            'phone' => '01711114444',
            'address' => 'Dhaka',
            'status' => 'dispatched',
            'subtotal' => 500,
            'delivery_charge' => 80,
            'total' => 580,
            'placed_at' => now()->subDay(),
        ]);

        Livewire::actingAs($admin)
            ->test(AdminOrderForm::class, ['order' => $order])
            ->assertDontSee('Revert to Dispatched');
    }
}
