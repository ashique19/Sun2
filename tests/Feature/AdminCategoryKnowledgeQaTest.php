<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminCategoryEdit;
use App\Models\Category;
use App\Models\User;
use App\Support\CategoryKnowledgeQuestions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminCategoryKnowledgeQaTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_admin_can_manage_shared_questions_and_save_category_specific_answers(): void
    {
        $admin = $this->adminUser();
        $category = Category::query()->create([
            'name' => 'Nupur Collection',
            'slug' => 'nupur-collection',
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $component = Livewire::actingAs($admin)
            ->test(AdminCategoryEdit::class, ['category' => $category])
            ->assertSee('Category Q&A (Inbox Knowledge)')
            ->set('newQuestionText', 'জোড়া নাকি সিঙ্গেল?')
            ->call('addMasterQuestion');

        $addedId = (string) $component->get('selectedQuestionId');
        $this->assertNotSame('', $addedId);

        $component
            ->set('answerInput', 'জি আপু, নুপুর এক জোড়া (২ পিস)।')
            ->call('saveQaAnswer')
            ->assertSee('জি আপু, নুপুর এক জোড়া (২ পিস)।');

        $bullets = CategoryKnowledgeQuestions::bulletsForInbox($category->fresh()->ai_reply_notes);
        $this->assertSame(['জি আপু, নুপুর এক জোড়া (২ পিস)।'], $bullets);
    }
}
