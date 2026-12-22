<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminDesignStudio;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\Admin\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminDesignStudioTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_admin_can_generate_design_and_save_as_draft_product(): void
    {
        $admin = $this->adminUser();

        $brassCap = Material::query()->create([
            'name' => 'Brass Jhumka Cap',
            'unit' => 'pcs',
            'unit_cost' => 25.00,
            'stock_quantity' => 50,
        ]);

        $pearl = Material::query()->create([
            'name' => 'White Pearl 6mm',
            'unit' => 'pcs',
            'unit_cost' => 3.50,
            'stock_quantity' => 200,
        ]);

        // 1x1 transparent PNG
        $tinyPngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

        $mockGemini = Mockery::mock(GeminiClient::class);
        $mockGemini->shouldReceive('generateJsonFromParts')
            ->once()
            ->andReturn([
                'title' => 'Peacock Brass Pearl Jhumka',
                'concept_summary' => 'Classic Bengali brass jhumka finished with a ring of 6mm white pearls.',
                'assembly_steps' => [
                    'Attach 10 white pearls around the bottom rim of each brass cap.',
                    'Connect top stud using a brass jump ring.',
                ],
                'bom' => [
                    ['material_id' => $brassCap->id, 'material_name' => 'Brass Jhumka Cap', 'quantity' => 2, 'unit' => 'pcs', 'note' => 'Main bell'],
                    ['material_id' => $pearl->id, 'material_name' => 'White Pearl 6mm', 'quantity' => 20, 'unit' => 'pcs', 'note' => 'Rim drops'],
                ],
                'image_prompt' => 'Studio macro photo of handmade brass jhumka with white pearls on cream linen.',
            ]);

        $mockGemini->shouldReceive('generateImage')
            ->once()
            ->andReturn([
                'mime' => 'image/png',
                'base64' => $tinyPngBase64,
            ]);

        $this->app->instance(GeminiClient::class, $mockGemini);

        $component = Livewire::actingAs($admin)
            ->test(AdminDesignStudio::class)
            ->call('toggleMaterial', $brassCap->id)
            ->call('toggleMaterial', $pearl->id)
            ->call('generateDesign')
            ->assertSee('Peacock Brass Pearl Jhumka')
            ->assertSee('120.00')
            ->call('saveAsDraftProduct')
            ->assertSee('Open Draft Product');

        $product = Product::query()->where('name', 'Peacock Brass Pearl Jhumka')->first();
        $this->assertNotNull($product);
        $this->assertFalse((bool) $product->is_published);
        $this->assertCount(2, $product->materials);

        $img = ProductImage::query()->where('product_id', $product->id)->first();
        $this->assertNotNull($img);
        $this->assertTrue((bool) $img->is_admin_only);

        // Clean up generated test image file
        @unlink(public_path('img/'.$img->path));
    }
}
