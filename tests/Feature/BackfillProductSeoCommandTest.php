<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\Admin\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BackfillProductSeoCommandTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(array $overrides = []): Product
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'earrings'],
            ['name' => 'Earrings', 'is_active' => true],
        );

        return Product::query()->create(array_merge([
            'category_id' => $category->id,
            'name' => 'Oxidized Jhumka',
            'slug' => 'oxidized-jhumka-'.uniqid(),
            'sku' => 'OJ-'.uniqid(),
            'price' => 450,
            'purchase_price' => 180,
            'stock_quantity' => 10,
            'is_published' => true,
            'display_order' => 0,
        ], $overrides));
    }

    #[Test]
    public function backfill_command_fills_missing_meta_and_descriptions_without_clobbering_existing(): void
    {
        $missingAll = $this->createProduct([
            'name' => 'Pahari Alchora Set',
            'meta_title' => null,
            'meta_description' => null,
            'description' => null,
            'description_bn' => null,
        ]);

        $hasDescriptions = $this->createProduct([
            'name' => 'Brass Bala',
            'meta_title' => null,
            'meta_description' => 'Hand-written meta description.',
            'description' => '<p>Existing EN</p>',
            'description_bn' => '<p>বিদ্যমান বাংলা</p>',
        ]);

        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldReceive('isConfigured')->andReturn(true);
        $gemini->shouldReceive('generateJsonFromParts')
            ->twice()
            ->andReturn(
                [
                    'meta_title' => 'Pahari Alchora Set — সুন্দরীতমা | Sundoritoma',
                    'meta_description' => 'Buy Pahari Alchora Set at ৳450 from সুন্দরীতমা with Cash on Delivery across Bangladesh.',
                    'description' => '<p>Handcrafted ethnic necklace set.</p>',
                    'description_bn' => '<p>সুন্দরীতমা থেকে ঐতিহ্যবাহী পাহাড়ি আলছড়া।</p>',
                ],
                [
                    'meta_title' => 'Brass Bala Bangle | Sundoritoma',
                    'meta_description' => 'Should not overwrite existing meta description.',
                ],
            );
        $this->app->instance(GeminiClient::class, $gemini);

        $this->artisan('products:backfill-seo', ['--limit' => 10, '--delay-ms' => 0])
            ->assertExitCode(0);

        $missingAll->refresh();
        $this->assertSame('Pahari Alchora Set — সুন্দরিতমা | Sundoritoma', $missingAll->meta_title);
        $this->assertStringContainsString('সুন্দরিতমা', (string) $missingAll->meta_description);
        $this->assertSame('<p>Handcrafted ethnic necklace set.</p>', $missingAll->description);
        $this->assertStringContainsString('সুন্দরিতমা', (string) $missingAll->description_bn);

        $hasDescriptions->refresh();
        $this->assertSame('Brass Bala Bangle | Sundoritoma', $hasDescriptions->meta_title);
        $this->assertSame('Hand-written meta description.', $hasDescriptions->meta_description);
        $this->assertSame('<p>Existing EN</p>', $hasDescriptions->description);
        $this->assertSame('<p>বিদ্যমান বাংলা</p>', $hasDescriptions->description_bn);
    }

    #[Test]
    public function dry_run_reports_count_without_calling_gemini(): void
    {
        $this->createProduct(['meta_title' => null]);

        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldNotReceive('generateJsonFromParts');
        $this->app->instance(GeminiClient::class, $gemini);

        $this->artisan('products:backfill-seo', ['--dry-run' => true])
            ->expectsOutputToContain('Dry run: 1 published product(s) need SEO backfill')
            ->assertExitCode(0);
    }
}
