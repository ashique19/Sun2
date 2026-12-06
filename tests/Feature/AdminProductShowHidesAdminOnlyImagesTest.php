<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminProductShow;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProductShowHidesAdminOnlyImagesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_product_show_hides_admin_only_inbox_tag_images(): void
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $product = Product::query()->create([
            'name' => 'Kundan Necklace',
            'slug' => 'kundan-necklace',
            'sku' => 'KN-1',
            'price' => 1350,
            'is_published' => true,
            'display_order' => 1,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'img/catalog/public-photo.jpg',
            'alt' => 'Public Catalog Photo',
            'sort_order' => 1,
            'is_primary' => true,
            'is_admin_only' => false,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'img/catalog/inbox-screenshot.jpg',
            'alt' => 'Inbox tag #7216',
            'sort_order' => 2,
            'is_primary' => false,
            'is_admin_only' => true,
        ]);

        Livewire::actingAs($admin)
            ->test(AdminProductShow::class, ['product' => $product])
            ->assertSee('Public Catalog Photo')
            ->assertDontSee('Inbox tag #7216');
    }
}
