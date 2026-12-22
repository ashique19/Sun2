<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontSeoFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_paginated_shop_uses_self_referencing_canonical_and_faceted_shop_uses_base_canonical(): void
    {
        $category = Category::create([
            'name' => 'Earrings',
            'slug' => 'earrings',
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 26; $i++) {
            Product::create([
                'category_id' => $category->id,
                'name' => 'Product '.$i,
                'slug' => 'product-'.$i,
                'price' => 350,
                'stock_quantity' => 5,
                'is_published' => true,
            ]);
        }

        $page2Response = $this->get('/shop?page=2');
        $page2Response->assertOk();
        $page2Response->assertSee('<link rel="canonical" href="'.route('shop', ['page' => 2]).'">', false);

        $facetedResponse = $this->get('/shop?sort=price_asc&page=2');
        $facetedResponse->assertOk();
        $facetedResponse->assertSee('<link rel="canonical" href="'.route('shop').'">', false);
        $facetedResponse->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_product_page_renders_json_ld_and_preload_image_in_head(): void
    {
        $category = Category::create([
            'name' => 'Earrings',
            'slug' => 'earrings-2',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Handmade Brass Jhumka',
            'slug' => 'handmade-brass-jhumka',
            'price' => 450,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/jhumka.jpg',
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        $response = $this->get(route('product.show', $product));
        $response->assertOk();

        $html = $response->getContent();
        $head = explode('</head>', $html, 2)[0] ?? '';

        $this->assertStringContainsString('"@type":"Product"', str_replace(' ', '', $head));
        $this->assertStringContainsString('"@type":"BreadcrumbList"', str_replace(' ', '', $head));
        $this->assertStringContainsString('<link rel="preload" as="image"', $head);
        $this->assertStringContainsString('fetchpriority="high"', $head);
    }

    public function test_category_page_renders_breadcrumb_json_ld_in_head(): void
    {
        $category = Category::create([
            'name' => 'Earrings',
            'slug' => 'earrings-3',
            'is_active' => true,
        ]);

        $response = $this->get(route('category.show', $category));
        $response->assertOk();

        $html = $response->getContent();
        $head = explode('</head>', $html, 2)[0] ?? '';

        $this->assertStringContainsString('"@type":"BreadcrumbList"', str_replace(' ', '', $head));
    }
}
