<?php

namespace Tests\Feature;

use App\Livewire\StorefrontCategory;
use App\Livewire\StorefrontShop;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductTag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontTagFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_page_filters_products_with_faceted_tag_groups(): void
    {
        $category = Category::query()->create([
            'name' => 'Nupur Collection',
            'slug' => 'nupur-collection',
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $oxi = ProductTag::query()->create(['group' => 'material', 'name' => 'Oxi', 'slug' => 'oxi']);
        $brass = ProductTag::query()->create(['group' => 'material', 'name' => 'Brass', 'slug' => 'brass']);
        $silver = ProductTag::query()->create(['group' => 'color', 'name' => 'Silver', 'slug' => 'silver']);
        $golden = ProductTag::query()->create(['group' => 'color', 'name' => 'Golden', 'slug' => 'golden']);

        $p1 = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Oxi Silver Nupur',
            'slug' => 'oxi-silver-nupur',
            'price' => 500,
            'purchase_price' => 200,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $p1->tags()->attach([$oxi->id, $silver->id]);

        $p2 = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Brass Golden Nupur',
            'slug' => 'brass-golden-nupur',
            'price' => 600,
            'purchase_price' => 250,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $p2->tags()->attach([$brass->id, $golden->id]);

        Livewire::test(StorefrontCategory::class, ['category' => $category])
            ->assertSee('Oxi Silver Nupur')
            ->assertSee('Brass Golden Nupur')
            ->call('toggleTag', 'oxi')
            ->assertSee('Oxi Silver Nupur')
            ->assertDontSee('Brass Golden Nupur')
            ->call('toggleTag', 'golden')
            ->assertDontSee('Oxi Silver Nupur')
            ->assertDontSee('Brass Golden Nupur')
            ->call('clearFilters')
            ->assertSee('Oxi Silver Nupur')
            ->assertSee('Brass Golden Nupur');
    }

    public function test_shop_page_filters_products_by_tags(): void
    {
        $category = Category::query()->create([
            'name' => 'Rings',
            'slug' => 'rings',
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $adjustable = ProductTag::query()->create(['group' => 'size', 'name' => 'Adjustable', 'slug' => 'adjustable']);

        $p1 = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Adjustable Brass Ring',
            'slug' => 'adjustable-brass-ring',
            'price' => 300,
            'purchase_price' => 100,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $p1->tags()->attach([$adjustable->id]);

        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Fixed Size Ring',
            'slug' => 'fixed-size-ring',
            'price' => 350,
            'purchase_price' => 120,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        Livewire::test(StorefrontShop::class)
            ->assertSee('Adjustable Brass Ring')
            ->assertSee('Fixed Size Ring')
            ->call('toggleTag', 'adjustable')
            ->assertSee('Adjustable Brass Ring')
            ->assertDontSee('Fixed Size Ring');
    }
}
