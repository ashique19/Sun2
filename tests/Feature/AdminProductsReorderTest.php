<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminProducts;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProductsReorderTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_admin_can_reorder_products_when_all_start_with_zero_display_order(): void
    {
        $admin = $this->adminUser();

        $p1 = Product::query()->create(['name' => 'First', 'slug' => 'first', 'price' => 100, 'stock_quantity' => 5, 'display_order' => 0]);
        $p2 = Product::query()->create(['name' => 'Second', 'slug' => 'second', 'price' => 200, 'stock_quantity' => 5, 'display_order' => 0]);
        $p3 = Product::query()->create(['name' => 'Third', 'slug' => 'third', 'price' => 300, 'stock_quantity' => 5, 'display_order' => 0]);

        Livewire::actingAs($admin)
            ->test(AdminProducts::class)
            ->call('reorderProducts', [$p1->id, $p3->id, $p2->id])
            ->assertSet('message', 'Product order updated.');

        $orderedIds = Product::query()
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->pluck('id')
            ->all();

        $this->assertSame([$p1->id, $p3->id, $p2->id], $orderedIds);
    }

    public function test_admin_can_reorder_products_with_existing_distinct_display_orders(): void
    {
        $admin = $this->adminUser();

        $p1 = Product::query()->create(['name' => 'Alpha', 'slug' => 'alpha', 'price' => 100, 'stock_quantity' => 5, 'display_order' => 10]);
        $p2 = Product::query()->create(['name' => 'Beta', 'slug' => 'beta', 'price' => 200, 'stock_quantity' => 5, 'display_order' => 20]);
        $p3 = Product::query()->create(['name' => 'Gamma', 'slug' => 'gamma', 'price' => 300, 'stock_quantity' => 5, 'display_order' => 30]);

        Livewire::actingAs($admin)
            ->test(AdminProducts::class)
            ->call('reorderProducts', [$p3->id, $p1->id, $p2->id]);

        $this->assertSame(10, (int) $p3->fresh()->display_order);
        $this->assertSame(20, (int) $p1->fresh()->display_order);
        $this->assertSame(30, (int) $p2->fresh()->display_order);
    }
}
