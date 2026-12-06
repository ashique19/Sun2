<?php

namespace Tests\Feature;

use App\Livewire\PublicProductShare;
use App\Models\Product;
use App\Models\ProductShareList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PublicProductShareManageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_can_add_product_and_change_quantity_on_share_list(): void
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $product = Product::query()->create([
            'name' => 'Pearl Jhumka',
            'slug' => 'pearl-jhumka',
            'sku' => 'PJ-101',
            'price' => 450,
            'is_published' => true,
            'display_order' => 1,
        ]);

        $share = ProductShareList::query()->create([
            'token' => str_repeat('a', 48),
            'items' => [[
                'key' => 'row-1',
                'product_id' => 9999,
                'name' => 'Existing Bangle',
                'quantity' => 2,
                'image' => null,
            ]],
            'expires_at' => now()->addDay(),
        ]);

        Livewire::actingAs($admin)
            ->test(PublicProductShare::class, ['token' => $share->token])
            ->set('productSearch', 'PJ-101')
            ->assertSee('Pearl Jhumka')
            ->set('addQuantity', 3)
            ->call('addProduct', $product->id)
            ->assertSet('productSearch', '')
            ->assertSet('addQuantity', 1)
            ->call('adjustQuantity', 'row-1', 2)
            ->call('setQuantity', 'row-1', 5);

        $share->refresh();
        $items = collect($share->items);

        $this->assertCount(2, $items);
        $this->assertSame(5, $items->firstWhere('key', 'row-1')['quantity']);
        $this->assertSame(3, $items->firstWhere('product_id', $product->id)['quantity']);
    }

    #[Test]
    public function guest_cannot_add_product_or_change_quantity_on_share_list(): void
    {
        $product = Product::query()->create([
            'name' => 'Gold Choker',
            'slug' => 'gold-choker',
            'sku' => 'GC-202',
            'price' => 950,
            'is_published' => true,
            'display_order' => 1,
        ]);

        $share = ProductShareList::query()->create([
            'token' => str_repeat('d', 48),
            'items' => [[
                'key' => 'row-1',
                'product_id' => 8888,
                'name' => 'Existing Ring',
                'quantity' => 2,
                'image' => null,
            ]],
            'expires_at' => now()->addDay(),
        ]);

        Livewire::test(PublicProductShare::class, ['token' => $share->token])
            ->assertDontSee('Search product name or SKU to add')
            ->call('addProduct', $product->id)
            ->call('adjustQuantity', 'row-1', 3)
            ->call('setQuantity', 'row-1', 9);

        $share->refresh();

        $this->assertCount(1, $share->items);
        $this->assertSame(2, $share->items[0]['quantity']);
    }
}
