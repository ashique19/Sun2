<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminProductEdit;
use App\Models\Category;
use App\Models\ProductTag;
use App\Models\User;
use App\Services\Admin\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProductAutofillFromImageTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    #[Test]
    public function create_product_defaults_to_media_tab_first_and_shows_autofill_button(): void
    {
        $this->actingAs($this->adminUser());

        Livewire::test(AdminProductEdit::class)
            ->assertSeeHtml("activeTab: 'media'")
            ->assertSeeHtml('data-product-autofill-btn')
            ->assertSee('Autofill from photos');
    }

    #[Test]
    public function autofill_from_images_populates_product_fields_and_dispatches_event(): void
    {
        $this->actingAs($this->adminUser());

        $nupur = Category::query()->create([
            'name' => 'নূপুর',
            'slug' => 'nupur-collection',
            'display_order' => 1,
            'is_active' => true,
        ]);

        $brassTag = ProductTag::query()->create([
            'name' => 'পিতল',
            'slug' => 'brass',
            'group_key' => 'material',
        ]);

        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldReceive('isConfigured')->atLeast()->once()->andReturn(true);
        $gemini->shouldReceive('generateJsonFromParts')->once()->andReturn([
            'name' => 'পিতলের ঘুঙুর নূপুর',
            'category_id' => $nupur->id,
            'price_unit' => 'জোড়া',
            'tag_ids' => [$brassTag->id, 999999],
            'description' => '<p>Handcrafted brass anklet with traditional ghungroo bells.</p>',
            'description_bn' => '<p>সুন্দরিতমা অরিজিনাল পিতলের তৈরি ঐতিহ্যবাহী ঘুঙুর নূপুর।</p>',
            'meta_title' => 'পিতলের ঘুঙুর নূপুর | সুন্দরিতমা',
            'meta_description' => 'অরিজিনাল পিতলের ঘুঙুর নূপুর কিনুন সুন্দরিতমা থেকে।',
        ]);
        $this->app->instance(GeminiClient::class, $gemini);

        $file = UploadedFile::fake()->image('nupur.jpg', 400, 400);

        Livewire::test(AdminProductEdit::class)
            ->set('autofillImages', [$file])
            ->call('autofillFromImages')
            ->assertHasNoErrors()
            ->assertSet('name', 'পিতলের ঘুঙুর নূপুর')
            ->assertSet('category_id', $nupur->id)
            ->assertSet('price_unit', 'জোড়া')
            ->assertSet('selectedTagIds', [$brassTag->id])
            ->assertSet('meta_title', 'পিতলের ঘুঙুর নূপুর | সুন্দরিতমা')
            ->assertSet('meta_description', 'অরিজিনাল পিতলের ঘুঙুর নূপুর কিনুন সুন্দরিতমা থেকে।')
            ->assertSet('autofillError', null)
            ->assertDispatched('product-autofilled');
    }
}
