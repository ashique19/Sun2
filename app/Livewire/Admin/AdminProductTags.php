<?php

namespace App\Livewire\Admin;

use App\Models\Category;
use App\Models\CategoryTagReply;
use App\Models\ProductTag;
use App\Support\AdminAccess;
use App\Support\CategoryKnowledgeQuestions;
use App\Support\ProductTagGroups;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Product Tags')]
#[Layout('components.layouts.admin')]
class AdminProductTags extends Component
{
    #[Url]
    public string $activeGroup = 'material';

    public bool $showGroupManager = false;

    public string $newGroupLabel = '';

    public ?string $editingGroupKey = null;

    public string $editingGroupLabel = '';

    public ?int $editingTagId = null;

    public bool $showTagForm = false;

    public string $tagName = '';

    public string $tagGroup = 'material';

    public bool $tagActive = true;

    /** @var array<string, string> */
    public array $qaAnswers = [];

    public string $selectedQuestionId = 'color_guarantee';

    /** @var array<int, array<string, string>> category_id => [question_id => answer] */
    public array $categoryOverrides = [];

    public string $overrideCategoryId = '';

    public string $overrideQuestionId = 'color_guarantee';

    public ?string $statusMessage = null;

    public function mount(): void
    {
        AdminAccess::ensureStaffAdmin();
        $groups = ProductTagGroups::all();
        if (! isset($groups[$this->activeGroup])) {
            $this->activeGroup = array_key_first($groups) ?? 'material';
        }
        $this->tagGroup = $this->activeGroup;
    }

    public function selectGroup(string $group): void
    {
        $this->activeGroup = $group;
        $this->showTagForm = false;
        $this->editingTagId = null;
        $this->statusMessage = null;
    }

    public function addGroup(): void
    {
        AdminAccess::ensureStaffAdmin();
        $this->validate(['newGroupLabel' => ['required', 'string', 'max:50']]);
        $created = ProductTagGroups::add($this->newGroupLabel);
        $this->newGroupLabel = '';
        $this->activeGroup = $created['key'];
        $this->statusMessage = "Group \"{$created['label']}\" added.";
    }

    public function startRenameGroup(string $key): void
    {
        $groups = ProductTagGroups::all();
        if (! isset($groups[$key])) {
            return;
        }
        $this->editingGroupKey = $key;
        $this->editingGroupLabel = $groups[$key];
    }

    public function saveRenameGroup(): void
    {
        AdminAccess::ensureStaffAdmin();
        if ($this->editingGroupKey === null) {
            return;
        }
        $this->validate(['editingGroupLabel' => ['required', 'string', 'max:50']]);
        ProductTagGroups::rename($this->editingGroupKey, $this->editingGroupLabel);
        $this->editingGroupKey = null;
        $this->editingGroupLabel = '';
        $this->statusMessage = 'Group renamed.';
    }

    public function removeGroup(string $key): void
    {
        AdminAccess::ensureStaffAdmin();
        ProductTagGroups::remove($key);
        $groups = ProductTagGroups::all();
        if (! isset($groups[$this->activeGroup])) {
            $this->activeGroup = array_key_first($groups) ?? 'material';
        }
        $this->statusMessage = 'Group removed.';
    }

    public function startCreateTag(): void
    {
        $this->editingTagId = null;
        $this->tagName = '';
        $this->tagGroup = $this->activeGroup;
        $this->tagActive = true;
        $this->qaAnswers = [];
        $this->categoryOverrides = [];
        $this->overrideCategoryId = '';
        $this->showTagForm = true;
        $this->statusMessage = null;
    }

    public function startEditTag(int $tagId): void
    {
        $tag = ProductTag::query()->with('categoryReplies')->find($tagId);
        if (! $tag) {
            return;
        }

        $this->editingTagId = $tag->id;
        $this->tagName = $tag->name;
        $this->tagGroup = $tag->group;
        $this->tagActive = (bool) $tag->is_active;
        $this->qaAnswers = CategoryKnowledgeQuestions::parseAnswers($tag->ai_reply_notes);

        $this->categoryOverrides = [];
        foreach ($tag->categoryReplies as $reply) {
            $decoded = CategoryKnowledgeQuestions::parseAnswers($reply->ai_reply_notes);
            if ($decoded !== []) {
                $this->categoryOverrides[(int) $reply->category_id] = $decoded;
            }
        }

        $this->overrideCategoryId = '';
        $this->showTagForm = true;
        $this->statusMessage = null;
    }

    public function cancelTagForm(): void
    {
        $this->showTagForm = false;
        $this->editingTagId = null;
    }

    public function saveTag(): void
    {
        AdminAccess::ensureStaffAdmin();
        $this->validate([
            'tagName' => ['required', 'string', 'max:100'],
            'tagGroup' => ['required', 'string', 'max:64'],
        ]);

        $encodedQa = CategoryKnowledgeQuestions::encodeAnswers($this->qaAnswers);

        if ($this->editingTagId) {
            $tag = ProductTag::query()->findOrFail($this->editingTagId);
            $tag->update([
                'name' => trim($this->tagName),
                'group' => $this->tagGroup,
                'is_active' => $this->tagActive,
                'ai_reply_notes' => $encodedQa,
            ]);
        } else {
            $tag = ProductTag::query()->create([
                'name' => trim($this->tagName),
                'group' => $this->tagGroup,
                'is_active' => $this->tagActive,
                'ai_reply_notes' => $encodedQa,
            ]);
        }

        // Sync Category + Tag Q&A overrides
        CategoryTagReply::query()->where('product_tag_id', $tag->id)->delete();
        foreach ($this->categoryOverrides as $categoryId => $answers) {
            $encoded = CategoryKnowledgeQuestions::encodeAnswers($answers);
            if ($encoded !== null) {
                CategoryTagReply::query()->create([
                    'category_id' => (int) $categoryId,
                    'product_tag_id' => $tag->id,
                    'ai_reply_notes' => $encoded,
                ]);
            }
        }

        $this->activeGroup = $this->tagGroup;
        $this->showTagForm = false;
        $this->editingTagId = null;
        $this->statusMessage = "Tag \"{$tag->name}\" saved.";
    }

    public function deleteTag(int $tagId): void
    {
        AdminAccess::ensureStaffAdmin();
        $tag = ProductTag::query()->find($tagId);
        if (! $tag) {
            return;
        }
        $name = $tag->name;
        $tag->delete();
        $this->statusMessage = "Tag \"{$name}\" deleted.";
    }

    public function render()
    {
        $groups = ProductTagGroups::all();
        $tags = ProductTag::query()
            ->inGroup($this->activeGroup)
            ->withCount(['products', 'categoryReplies'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $questions = CategoryKnowledgeQuestions::all();
        $categories = Category::query()->orderBy('name')->get(['id', 'name']);

        return view('livewire.admin.admin-product-tags', [
            'groups' => $groups,
            'tags' => $tags,
            'questions' => $questions,
            'categories' => $categories,
        ]);
    }
}
