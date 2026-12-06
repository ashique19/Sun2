<?php

namespace Tests\Feature;

use App\Livewire\PublicProductShare;
use App\Models\Category;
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
    public function admin_can_filter_by_category_and_price_range_add_product_and_change_quantity(): void
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $earrings = Category::query()->create(['name' => 'Earrings', 'slug' => 'earrings']);
        $bangles = Category::query()->create(['name' => 'Bangles', 'slug' => 'bangles']);

        $matching = Product::query()->create([
            'category_id' => $earrings->id,
            'name' => 'Pearl Jhumka',
            'slug' => 'pearl-jhumka',
            'sku' => 'PJ-101',
            'price' => 450,
            'is_published' => true,
            'display_order' => 1,
        ]);

        Product::query()->create([
            'category_id' => $earrings->id,
            'name' => 'Expensive Jhumka',
            'slug' => 'expensive-jhumka',
            'sku' => 'EJ-102',
            'price' => 1500,
            'is_published' => true,
            'display_order' => 2,
        ]);

        Product::query()->create([
            'category_id' => $bangles->id,
            'name' => 'Gold Bangle',
            'slug' => 'gold-bangle',
            'sku' => 'GB-103',
            'price' => 450,
            'is_published' => true,
            'display_order' => 3,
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
            ->set('filterCategoryId', (string) $earrings->id)
            ->set('minPrice', '300')
            ->set('maxPrice', '600')
            ->assertSee('Pearl Jhumka')
            ->assertDontSee('Expensive Jhumka')
            ->assertDontSee('Gold Bangle')
            ->set('addQuantity', 3)
            ->call('addProduct', $matching->id)
            ->assertSet('addQuantity', 1)
            ->call('adjustQuantity', 'row-1', 2)
            ->call('setQuantity', 'row-1', 5);

        $share->refresh();
        $items = collect($share->items);

        $this->assertCount(2, $items);
        $this->assertSame(5, $items->firstWhere('key', 'row-1')['quantity']);
        $this->assertSame(3, $items->firstWhere('product_id', $matching->id)['quantity']);
    }

    #[Test]
    public function ticking_item_persists_taken_status_across_reload_and_toggles_back(): void
    {
        $share = ProductShareList::query()->create([
            'token' => str_repeat('e', 48),
            'items' => [[
                'key' => 'row-1',
                'product_id' => 7777,
                'name' => 'Kundan Necklace',
                'quantity' => 1,
                'image' => null,
            ]],
            'expires_at' => now()->addDay(),
        ]);

        Livewire::test(PublicProductShare::class, ['token' => $share->token])
            ->assertDontSee('নেয়া হয়েছে')
            ->call('toggleTaken', 'row-1')
            ->assertSee('নেয়া হয়েছে');

        $share->refresh();
        $this->assertTrue((bool) ($share->items[0]['taken'] ?? false));

        // Fresh mount simulates page reload; status persists and can be toggled back.
        Livewire::test(PublicProductShare::class, ['token' => $share->token])
            ->assertSee('নেয়া হয়েছে')
            ->call('toggleTaken', 'row-1')
            ->assertDontSee('নেয়া হয়েছে');

        $share->refresh();
        $this->assertFalse((bool) ($share->items[0]['taken'] ?? true));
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
            ->assertDontSee('All categories')
            ->call('addProduct', $product->id)
            ->call('adjustQuantity', 'row-1', 3)
            ->call('setQuantity', 'row-1', 9);

        $share->refresh();

        $this->assertCount(1, $share->items);
        $this->assertSame(2, $share->items[0]['quantity']);
    }
}
