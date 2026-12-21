<?php

namespace App\Livewire\Admin;

use App\Models\AiImagePrompt;
use App\Models\AiPromptGroup;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Recent AI Prompts')]
#[Layout('components.layouts.admin')]
class AdminAiRecentPrompts extends Component
{
    public ?string $message = null;

    public string $groupName = '';

    public string $groupDescription = '';

    public function delete(int $promptId): void
    {
        AiImagePrompt::query()
            ->ungrouped()
            ->whereKey($promptId)
            ->delete();

        $this->message = 'Prompt removed.';
    }

    /**
     * @param  list<int|string>  $orderedIds
     */
    public function createGroupFromOrderedPrompts(array $orderedIds): void
    {
        $this->groupName = trim($this->groupName);
        $this->groupDescription = trim($this->groupDescription);

        $ids = array_values(array_unique(array_filter(
            array_map('intval', $orderedIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            $this->addError('groupName', 'Select at least one prompt first.');

            return;
        }

        $validated = $this->validate([
            'groupName' => ['required', 'string', 'max:255'],
            'groupDescription' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'groupName' => 'group name',
            'groupDescription' => 'description',
        ]);

        $promptsById = AiImagePrompt::query()
            ->ungrouped()
            ->whereIn('id', $ids)
            ->get(['id', 'prompt'])
            ->keyBy('id');

        $orderedPrompts = [];
        foreach ($ids as $id) {
            if ($promptsById->has($id)) {
                $orderedPrompts[] = (string) $promptsById->get($id)->prompt;
            }
        }

        if ($orderedPrompts === []) {
            $this->addError('groupName', 'Selected prompts were not found.');

            return;
        }

        $group = DB::transaction(function () use ($validated, $orderedPrompts): AiPromptGroup {
            $nextSort = ((int) AiPromptGroup::query()->max('sort_order')) + 1;

            $group = AiPromptGroup::query()->create([
                'name' => $validated['groupName'],
                'description' => ($validated['groupDescription'] ?? '') !== '' ? $validated['groupDescription'] : null,
                'sort_order' => $nextSort,
            ]);

            foreach ($orderedPrompts as $index => $promptText) {
                AiImagePrompt::query()->create([
                    'ai_prompt_group_id' => $group->id,
                    'prompt' => $promptText,
                    'sort_order' => $index,
                    'use_count' => 0,
                ]);
            }

            return $group;
        });

        $this->redirectRoute('admin.ai-prompts.edit', $group, navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.admin-ai-recent-prompts', [
            'prompts' => AiImagePrompt::query()
                ->ungrouped()
                ->whereNotNull('last_used_at')
                ->orderByDesc('last_used_at')
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'prompt', 'use_count', 'last_used_at']),
        ]);
    }
}
