<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminProductEdit;
use App\Livewire\Admin\AdminProductShow;
use App\Models\Category;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductTag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProductDuplicateTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $role = Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function makeRichProduct(): Product
    {
        $category = Category::query()->create([
            'name' => 'Earrings',
            'slug' => 'earrings-'.uniqid(),
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Brass Jhumka',
            'slug' => 'brass-jhumka',
            'sku' => 'SKU-JHUMKA-1',
            'price' => 850,
            'purchase_price' => 300,
            'stock_quantity' => 12,
            'is_published' => true,
            'priced_image_path' => '/img/priced/test.jpg',
        ]);

        $tag = ProductTag::query()->create([
            'name' => 'Original Pitol',
            'slug' => 'original-pitol',
            'group' => 'material',
        ]);
        $product->tags()->attach($tag->id);

        $material = Material::query()->create([
            'name' => 'Brass Base',
            'unit' => 'pcs',
            'unit_cost' => 150,
            'stock_quantity' => 50,
        ]);
        $product->materials()->attach($material->id, ['quantity' => 2, 'is_primary' => true]);

        $product->costHeads()->create([
            'name' => 'Box',
            'amount' => 40,
            'sort_order' => 0,
        ]);

        return $product;
    }

    #[Test]
    public function duplicates_product_from_show_page_and_redirects_to_edit(): void
    {
        $source = $this->makeRichProduct();
        $srcDir = public_path('img/products/'.$source->id);
        File::ensureDirectoryExists($srcDir);
        file_put_contents($srcDir.'/photo.jpg', 'fake-jpg-bytes');
        $source->images()->create([
            'path' => '/img/products/'.$source->id.'/photo.jpg',
            'alt' => 'Jhumka front',
            'is_primary' => true,
            'is_admin_only' => false,
            'sort_order' => 0,
        ]);

        $component = Livewire::actingAs($this->adminUser())
            ->test(AdminProductShow::class, ['product' => $source])
            ->assertSee('Duplicate')
            ->call('duplicateProduct');

        $copy = Product::query()->where('id', '!=', $source->id)->first();
        $this->assertNotNull($copy);
        $this->assertSame('Brass Jhumka (Copy)', $copy->name);
        $this->assertSame('brass-jhumka-copy', $copy->slug);
        $this->assertNull($copy->sku);
        $this->assertFalse((bool) $copy->is_published);
        $this->assertNull($copy->priced_image_path);
        $this->assertEquals(850, (float) $copy->price);
        $this->assertSame($source->tags()->pluck('product_tags.id')->all(), $copy->tags()->pluck('product_tags.id')->all());
        $this->assertSame(1, $copy->materials()->count());
        $this->assertSame(1, $copy->costHeads()->count());
        $this->assertSame(1, $copy->images()->count());
        $copiedImg = $copy->images()->first();
        $this->assertStringStartsWith('/img/products/'.$copy->id.'/', $copiedImg->path);
        $this->assertFileExists(public_path(ltrim($copiedImg->path, '/')));

        File::deleteDirectory($srcDir);
        File::deleteDirectory(public_path('img/products/'.$copy->id));

        $component->assertRedirect(route('admin.products.edit', $copy));
    }

    #[Test]
    public function duplicates_product_from_edit_page_and_redirects_to_edit(): void
    {
        $source = $this->makeRichProduct();

        $component = Livewire::actingAs($this->adminUser())
            ->test(AdminProductEdit::class, ['product' => $source])
            ->assertSee('Duplicate')
            ->call('duplicateProduct');

        $copy = Product::query()->where('id', '!=', $source->id)->first();
        $this->assertNotNull($copy);
        $this->assertSame('Brass Jhumka (Copy)', $copy->name);
        $this->assertFalse((bool) $copy->is_published);

        $component->assertRedirect(route('admin.products.edit', $copy));
    }

    #[Test]
    public function changing_name_auto_updates_slug_on_edit(): void
    {
        $product = $this->makeRichProduct();

        Livewire::actingAs($this->adminUser())
            ->test(AdminProductEdit::class, ['product' => $product])
            ->set('name', 'Silver Oxidized Jhumka')
            ->assertSet('slug', 'silver-oxidized-jhumka');
    }
}
