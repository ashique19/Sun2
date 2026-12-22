<?php

namespace Tests\Feature;

use App\Livewire\StorefrontShop;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductTag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StorefrontSearchAndFilterTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function banglish_and_bangla_synonym_search_matches_name_category_and_tags(): void
    {
        $category = Category::query()->create([
            'name' => 'নূপুর সমগ্র',
            'slug' => 'nupur-somogro',
            'is_active' => true,
        ]);

        $oxiTag = ProductTag::query()->create([
            'name' => 'অক্সি (Oxi)',
            'slug' => 'oxi',
            'group' => 'material',
        ]);

        $nupur = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'পাহাড়ি নূপুর',
            'slug' => 'pahari-nupur',
            'price' => 850,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $nupur->tags()->attach($oxiTag->id);

        $ring = Product::query()->create([
            'name' => 'Golden Finger Ring',
            'slug' => 'golden-ring',
            'price' => 450,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        $found = Product::query()->published()->searchTerm('oxi nupur')->pluck('id')->all();
        $this->assertSame([$nupur->id], $found);

        $foundRing = Product::query()->published()->searchTerm('আংটি')->pluck('id')->all();
        $this->assertSame([$ring->id], $foundRing);
    }

    #[Test]
    public function live_search_suggest_returns_published_matches_only(): void
    {
        $published = Product::query()->create([
            'name' => 'অরিজিনাল পিতলের বালা',
            'slug' => 'pitol-bala',
            'price' => 1200,
            'is_published' => true,
        ]);

        Product::query()->create([
            'name' => 'Draft পিতলের বালা',
            'slug' => 'draft-pitol-bala',
            'price' => 900,
            'is_published' => false,
        ]);

        $this->getJson(route('search.suggest', ['q' => 'pitol bala']))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $published->id)
            ->assertJsonPath('items.0.price', '৳1,200');
    }

    #[Test]
    public function shop_filters_by_min_and_max_price(): void
    {
        Product::query()->create([
            'name' => 'Budget Ring',
            'slug' => 'budget-ring',
            'price' => 300,
            'is_published' => true,
        ]);

        Product::query()->create([
            'name' => 'Mid Necklace',
            'slug' => 'mid-necklace',
            'price' => 950,
            'is_published' => true,
        ]);

        Product::query()->create([
            'name' => 'Luxury Set',
            'slug' => 'luxury-set',
            'price' => 2800,
            'is_published' => true,
        ]);

        Livewire::test(StorefrontShop::class)
            ->set('minPrice', '500')
            ->set('maxPrice', '1500')
            ->assertSee('Mid Necklace')
            ->assertDontSee('Budget Ring')
            ->assertDontSee('Luxury Set');
    }
}
