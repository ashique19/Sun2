<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminProductTags;
use App\Models\Category;
use App\Models\CategoryTagReply;
use App\Models\Product;
use App\Models\ProductTag;
use App\Models\User;
use App\Services\Channels\InboxProductQaAutomationService;
use App\Support\CategoryKnowledgeQuestions;
use App\Support\ProductTagGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProductTagsAndLayeredQaTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_admin_can_manage_tag_groups_and_tags_with_category_overrides(): void
    {
        $admin = $this->adminUser();

        $category = Category::query()->create([
            'name' => 'নূপুর সমগ্র',
            'slug' => 'nupur-somogro',
            'is_active' => true,
            'is_homepage' => true,
        ]);

        Livewire::actingAs($admin)
            ->test(AdminProductTags::class)
            ->set('newGroupLabel', 'Occasion')
            ->call('addGroup')
            ->assertSet('activeGroup', 'occasion')
            ->call('selectGroup', 'material')
            ->call('startCreateTag')
            ->set('tagName', 'অক্সি')
            ->set('qaAnswers.color_guarantee', 'Tag default 2 years')
            ->set("categoryOverrides.{$category->id}.color_guarantee", 'Nupur Oxi specific 3 years')
            ->call('saveTag')
            ->assertSee('অক্সি');

        $this->assertArrayHasKey('occasion', ProductTagGroups::all());

        $tag = ProductTag::query()->where('name', 'অক্সি')->first();
        $this->assertNotNull($tag);
        $this->assertSame(
            ['color_guarantee' => 'Tag default 2 years'],
            CategoryKnowledgeQuestions::parseAnswers($tag->ai_reply_notes),
        );

        $override = CategoryTagReply::query()
            ->where('category_id', $category->id)
            ->where('product_tag_id', $tag->id)
            ->first();
        $this->assertNotNull($override);
        $this->assertSame(
            ['color_guarantee' => 'Nupur Oxi specific 3 years'],
            CategoryKnowledgeQuestions::parseAnswers($override->ai_reply_notes),
        );
    }

    public function test_layered_qa_resolution_follows_category_tag_category_tag_product_priority(): void
    {
        $category = Category::query()->create([
            'name' => 'নূপুর সমগ্র',
            'slug' => 'nupur-layered',
            'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers([
                'color_guarantee' => 'Category default color',
                'size_fit' => 'Category default size',
                'water_care' => 'Category default water',
            ]),
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $tag = ProductTag::query()->create([
            'group' => 'material',
            'name' => 'অক্সি',
            'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers([
                'color_guarantee' => 'Tag default color',
                'water_care' => 'Tag default water',
            ]),
        ]);

        CategoryTagReply::query()->create([
            'category_id' => $category->id,
            'product_tag_id' => $tag->id,
            'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers([
                'color_guarantee' => 'Category+Tag override color',
            ]),
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Special Oxi Nupur',
            'slug' => 'special-oxi-nupur',
            'price' => 500,
            'purchase_price' => 220,
            'stock_quantity' => 5,
            'is_published' => true,
            'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers([
                'water_care' => 'Product override water',
            ]),
        ]);
        $product->tags()->attach($tag->id);

        $resolved = app(InboxProductQaAutomationService::class)
            ->resolveLayeredAnswers($product->fresh(['category', 'materials', 'tags']));

        $this->assertSame('Category default size', $resolved['size_fit']);
        $this->assertSame('Category+Tag override color', $resolved['color_guarantee']);
        $this->assertSame('Product override water', $resolved['water_care']);
    }
}
