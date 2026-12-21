<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminAiRecentPrompts;
use App\Models\AiImagePrompt;
use App\Models\AiPromptGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminAiRecentPromptsTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $role = Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    #[Test]
    public function creates_prompt_group_in_selected_drag_order(): void
    {
        $first = AiImagePrompt::query()->create([
            'prompt' => 'Remove background cleanly',
            'use_count' => 3,
            'last_used_at' => now()->subHour(),
        ]);

        $second = AiImagePrompt::query()->create([
            'prompt' => 'Add warm studio jewelry lighting',
            'use_count' => 2,
            'last_used_at' => now(),
        ]);

        $component = Livewire::actingAs($this->adminUser())
            ->test(AdminAiRecentPrompts::class)
            ->set('groupName', 'Studio Polish')
            ->set('groupDescription', '2-step jewelry polish')
            ->call('createGroupFromOrderedPrompts', [$second->id, $first->id]);

        $group = AiPromptGroup::query()->where('name', 'Studio Polish')->first();
        $this->assertNotNull($group);
        $this->assertSame('2-step jewelry polish', $group->description);

        $steps = AiImagePrompt::query()
            ->where('ai_prompt_group_id', $group->id)
            ->orderBy('sort_order')
            ->pluck('prompt')
            ->all();

        $this->assertSame([
            'Add warm studio jewelry lighting',
            'Remove background cleanly',
        ], $steps);

        $component->assertRedirect(route('admin.ai-prompts.edit', $group));
    }

    #[Test]
    public function validates_group_name_and_non_empty_selection(): void
    {
        Livewire::actingAs($this->adminUser())
            ->test(AdminAiRecentPrompts::class)
            ->set('groupName', '')
            ->call('createGroupFromOrderedPrompts', [])
            ->assertHasErrors(['groupName']);

        $this->assertSame(0, AiPromptGroup::query()->count());
    }
}
