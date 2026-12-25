<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\Channels\InboxProductQaAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboxNupurQaTest extends TestCase
{
    use RefreshDatabase;

    public function test_nupur_category_matches_baby_size_and_color_guarantee_qa(): void
    {
        $nupurCategory = Category::create([
            'name' => 'নূপুর সমগ্র',
            'slug' => 'nupur-collection',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $nupurCategory->id,
            'name' => 'পিতলের নুপুর',
            'slug' => 'pitoler-nupur-qa',
            'price' => 800,
            'stock_quantity' => 10,
            'is_published' => true,
        ]);
        $product->load('category');

        $service = app(InboxProductQaAutomationService::class);

        $baby = $service->nupurCategoryQa($product, 'Baby jonno hobe?');
        $this->assertNotNull($baby);
        $this->assertSame('nupur_baby_size', $baby['id']);
        $this->assertSame('সাইজ দিলে সাইজ মত কেটে দেয়া যাবে। দাম একই থাকবে।', $baby['body']);

        $babyBn = $service->nupurCategoryQa($product, 'বাচ্চাদের জন্য হবে?');
        $this->assertNotNull($babyBn);
        $this->assertSame('nupur_baby_size', $babyBn['id']);

        $color = $service->nupurCategoryQa($product, 'Colour guarnty hobe');
        $this->assertNotNull($color);
        $this->assertSame('nupur_color_guarantee', $color['id']);
        $this->assertStringContainsString('কালার গ্যারান্টি ২ বছর।', $color['body']);
        $this->assertStringContainsString('ঠিকভাবে পরিষ্কার করে নিলে', $color['body']);

        $clean = $service->nupurCategoryQa($product, 'পরিষ্কার করব কিভাবে?');
        $this->assertNotNull($clean);
        $this->assertSame('nupur_cleaning', $clean['id']);
        $this->assertStringContainsString('পিতল কালার তেঁতুলের পানিতে', $clean['body']);
        $this->assertStringContainsString('অক্সি কালার', $clean['body']);

        $rough = $service->nupurCategoryQa($product, 'এ গুলো রাফ ইউজ করতে পারবো কি');
        $this->assertNotNull($rough);
        $this->assertSame('nupur_rough_use', $rough['id']);
        $this->assertStringContainsString('জি, রাফ ইউজ করতে পারবেন।', $rough['body']);

        $mat = $service->nupurCategoryQa($product, 'কীসের এটা');
        $this->assertNotNull($mat);
        $this->assertSame('nupur_material', $mat['id']);
        $this->assertSame('অরিজিনাল পিতলের নূপুর।', $mat['body']);

        $len = $service->nupurCategoryQa($product, 'কতো ইনচি');
        $this->assertNotNull($len);
        $this->assertSame('nupur_length', $len['id']);
        $this->assertStringContainsString('মোট ১২ ইঞ্চি।', $len['body']);
    }

    public function test_non_nupur_category_does_not_trigger_nupur_qa(): void
    {
        $earringsCategory = Category::create([
            'name' => 'Earrings',
            'slug' => 'earrings-qa',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $earringsCategory->id,
            'name' => 'Brass Jhumka',
            'slug' => 'brass-jhumka-qa',
            'price' => 450,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $product->load('category');

        $service = app(InboxProductQaAutomationService::class);

        $this->assertNull($service->nupurCategoryQa($product, 'Baby jonno hobe?'));
        $this->assertNull($service->nupurCategoryQa($product, 'Colour guarnty hobe'));
    }
}
