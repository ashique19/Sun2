<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminProductEdit;
use App\Livewire\Admin\AdminProducts;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Admin\ProductSeoBatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductSeoGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $role = Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function fakeGeminiSeoResponse(string $title, string $description): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'meta_title' => $title,
                            'meta_description' => $description,
                        ], JSON_UNESCAPED_UNICODE),
                    ]],
                ],
            ]],
        ];
    }

    #[Test]
    public function individual_product_edit_generates_and_rephrases_seo_with_gemini(): void
    {
        config([
            'gemini.api_key' => 'test-key',
            'gemini.model' => 'gemini-2.5-flash',
            'gemini.models' => ['gemini-2.5-flash'],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(
                $this->fakeGeminiSeoResponse(
                    'অক্সি নুপুর | সুন্দরিতমা',
                    'হাতের কাজের অরিজিনাল অক্সি নুপুর মাত্র ৮৫০ টাকায়। সারা বাংলাদেশে ক্যাশ অন ডেলিভারি — সুন্দরিতমা।'
                ),
                200
            ),
        ]);

        $category = Category::query()->create([
            'name' => 'নূপুর সমগ্র',
            'slug' => 'nupur',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'অক্সি নুপুর',
            'slug' => 'oksi-nupur',
            'price' => 850,
            'is_published' => true,
        ]);

        Livewire::actingAs($this->adminUser())
            ->test(AdminProductEdit::class, ['product' => $product])
            ->call('generateSeoWithAi')
            ->assertSet('meta_title', 'অক্সি নুপুর | সুন্দরিতমা')
            ->assertSet('meta_description', 'হাতের কাজের অরিজিনাল অক্সি নুপুর মাত্র ৮৫০ টাকায়। সারা বাংলাদেশে ক্যাশ অন ডেলিভারি — সুন্দরিতমা।');
    }

    #[Test]
    public function bulk_auto_fill_seo_updates_missing_products_and_stops_on_error(): void
    {
        config([
            'gemini.api_key' => 'test-key',
            'gemini.model' => 'gemini-2.5-flash',
            'gemini.models' => ['gemini-2.5-flash'],
        ]);

        $alreadyDone = Product::query()->create([
            'name' => 'Has SEO',
            'slug' => 'has-seo',
            'price' => 500,
            'meta_title' => 'Existing Title',
            'meta_description' => 'Existing Description',
            'is_published' => true,
        ]);

        $missingOne = Product::query()->create([
            'name' => 'Missing One',
            'slug' => 'missing-one',
            'price' => 700,
            'is_published' => true,
        ]);

        $missingTwo = Product::query()->create([
            'name' => 'Missing Two',
            'slug' => 'missing-two',
            'price' => 900,
            'is_published' => true,
        ]);

        Http::fakeSequence('generativelanguage.googleapis.com/*')
            ->push($this->fakeGeminiSeoResponse('Missing Two | Sundoritoma', 'Handcrafted Missing Two jewelry.'), 200)
            ->push(['error' => ['message' => 'Quota exceeded']], 429);

        Livewire::actingAs($this->adminUser())
            ->test(AdminProducts::class)
            ->call('openBulkSeoModal')
            ->assertSet('bulkSeoModalOpen', true)
            ->assertSet('bulkSeoScope', 'missing')
            ->assertSet('bulkSeoTotal', 2)
            ->call('startBulkSeo')
            ->assertSet('bulkSeoRunning', true);

        $this->artisan('products:generate-seo', ['--limit' => 5])->assertExitCode(0);

        $state = app(ProductSeoBatchService::class)->state();
        $this->assertFalse($state['running']);
        $this->assertSame(1, $state['updated']);
        $this->assertNotNull($state['error']);

        $this->assertSame('Existing Title', $alreadyDone->fresh()->meta_title);
        $this->assertSame('Missing Two | Sundoritoma', $missingTwo->fresh()->meta_title);
        $this->assertNull($missingOne->fresh()->meta_title);
    }
}
