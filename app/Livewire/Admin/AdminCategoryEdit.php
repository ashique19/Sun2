<?php

namespace App\Livewire\Admin;

use App\Models\Category;
use App\Services\Admin\CategoryImageService;
use App\Support\CategoryKnowledgeQuestions;
use App\Support\Fileinfo;
use App\Support\StorefrontAssets;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.admin')]
class AdminCategoryEdit extends Component
{
    use WithFileUploads;

    public ?Category $category = null;

    public string $name = '';

    public string $slug = '';

    public string $headline = '';

    public string $summary = '';

    public string $ai_reply_notes = '';

    /** @var array<string, string> */
    public array $qaAnswers = [];

    public string $selectedQuestionId = '';

    public string $answerInput = '';

    public bool $showManageQuestions = false;

    public string $newQuestionText = '';

    public ?string $thumb_image = null;

    public int $display_order = 0;

    public bool $is_active = true;

    public bool $is_homepage = true;

    /** @var mixed */
    public $thumbUpload = null;

    public bool $removeThumb = false;

    public ?string $message = null;

    public ?string $error = null;

    public function mount(?Category $category = null): void
    {
        if ($category?->exists) {
            $this->category = $category;
            $this->name = $category->name;
            $this->slug = $category->slug;
            $this->headline = (string) ($category->headline ?? '');
            $this->summary = (string) ($category->summary ?? '');
            $this->ai_reply_notes = (string) ($category->ai_reply_notes ?? '');
            $this->qaAnswers = CategoryKnowledgeQuestions::parseAnswers($category->ai_reply_notes);
            $this->thumb_image = $category->thumb_image;
            $this->display_order = (int) $category->display_order;
            $this->is_active = (bool) $category->is_active;
            $this->is_homepage = (bool) $category->is_homepage;
        }
    }

    public function title(): string
    {
        return $this->category ? 'Edit '.$this->category->name : 'Create Category';
    }

    public function updatedName(string $value): void
    {
        if ($this->category) {
            return;
        }

        $this->slug = Str::slug($value);
    }

    public function updatedThumbUpload(): void
    {
        $this->removeThumb = false;
        $this->error = null;
    }

    public function updatedSelectedQuestionId(string $value): void
    {
        $this->answerInput = $this->qaAnswers[$value] ?? '';
    }

    public function editQaAnswer(string $questionId): void
    {
        $this->selectedQuestionId = $questionId;
        $this->answerInput = $this->qaAnswers[$questionId] ?? '';
    }

    public function saveQaAnswer(): void
    {
        $qid = trim($this->selectedQuestionId);
        $answer = trim($this->answerInput);

        if ($qid === '' || $answer === '') {
            return;
        }

        $this->qaAnswers[$qid] = $answer;
        $this->selectedQuestionId = '';
        $this->answerInput = '';

        if ($this->category) {
            $this->category->update([
                'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers($this->qaAnswers),
            ]);
        }
    }

    public function removeQaAnswer(string $questionId): void
    {
        unset($this->qaAnswers[$questionId]);

        if ($this->selectedQuestionId === $questionId) {
            $this->answerInput = '';
        }

        if ($this->category) {
            $this->category->update([
                'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers($this->qaAnswers),
            ]);
        }
    }

    public function addMasterQuestion(): void
    {
        $text = trim($this->newQuestionText);
        if ($text === '') {
            return;
        }

        $created = CategoryKnowledgeQuestions::add($text);
        $this->newQuestionText = '';
        $this->selectedQuestionId = $created['id'];
        $this->answerInput = $this->qaAnswers[$created['id']] ?? '';
    }

    public function deleteMasterQuestion(string $questionId): void
    {
        CategoryKnowledgeQuestions::delete($questionId);
        unset($this->qaAnswers[$questionId]);

        if ($this->selectedQuestionId === $questionId) {
            $this->selectedQuestionId = '';
            $this->answerInput = '';
        }

        if ($this->category) {
            $this->category->update([
                'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers($this->qaAnswers),
            ]);
        }
    }

    public function clearThumbnail(): void
    {
        $this->thumbUpload = null;
        $this->removeThumb = true;
    }

    public function save(CategoryImageService $images): void
    {
        $this->message = null;
        $this->error = null;

        $isCreate = $this->category === null;

        $slugUnique = $this->category
            ? 'unique:categories,slug,'.$this->category->id
            : 'unique:categories,slug';

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:120', $slugUnique],
            'headline' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:500'],
            'display_order' => ['integer', 'min:0', 'max:32767'],
            'is_active' => ['boolean'],
            'is_homepage' => ['boolean'],
            'thumbUpload' => Fileinfo::storedImageRules(5120, required: false),
        ]);

        if ($validated['slug'] === '') {
            $validated['slug'] = Str::slug($validated['name']);
        }

        if (trim($this->selectedQuestionId) !== '' && trim($this->answerInput) !== '') {
            $this->qaAnswers[trim($this->selectedQuestionId)] = trim($this->answerInput);
            $this->selectedQuestionId = '';
            $this->answerInput = '';
        }

        $payload = [
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'headline' => $validated['headline'] ?: null,
            'summary' => $validated['summary'] ?: null,
            'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers($this->qaAnswers),
            'display_order' => $validated['display_order'],
            'is_active' => $validated['is_active'],
            'is_homepage' => $validated['is_homepage'],
        ];

        if ($this->category) {
            $this->category->update($payload);
        } else {
            $this->category = Category::query()->create($payload);
        }

        if ($this->removeThumb && ! $this->thumbUpload) {
            $images->clear($this->category);
            $this->thumb_image = null;
            $this->removeThumb = false;
        }

        if ($this->thumbUpload) {
            try {
                $this->thumb_image = $images->store($this->category->fresh(), $this->thumbUpload);
                $this->thumbUpload = null;
                $this->removeThumb = false;
            } catch (\Throwable $e) {
                report($e);
                $this->error = 'Could not save the thumbnail. Please try another image.';
                $this->category = $this->category->fresh();
                $this->thumb_image = $this->category->thumb_image;

                return;
            }
        }

        $this->category = $this->category->fresh();
        $this->thumb_image = $this->category->thumb_image;

        if ($isCreate) {
            $this->redirect(route('admin.categories.edit', $this->category), navigate: true);

            return;
        }

        $this->message = 'Category saved.';
    }

    public function delete(CategoryImageService $images): void
    {
        $this->error = null;
        $this->message = null;

        if (! $this->category) {
            return;
        }

        $this->category->loadCount('products');

        if ($this->category->products_count > 0) {
            $this->error = 'Cannot delete a category that still has products.';

            return;
        }

        $thumb = $this->category->thumb_image;
        $this->category->delete();
        $images->deleteLocalFile($thumb);

        $this->redirect(route('admin.categories'), navigate: true);
    }

    public function render()
    {
        $canDelete = $this->category
            && $this->category->products()->doesntExist();

        return view('livewire.admin.admin-category-edit', [
            'thumbPreviewUrl' => $this->thumbPreviewUrl(),
            'canDelete' => $canDelete,
            'masterQuestions' => CategoryKnowledgeQuestions::all(),
        ])->title($this->title());
    }

    private function thumbPreviewUrl(): ?string
    {
        if ($this->thumbUpload) {
            try {
                if (is_object($this->thumbUpload) && method_exists($this->thumbUpload, 'temporaryUrl')) {
                    return $this->thumbUpload->temporaryUrl();
                }
            } catch (\Throwable) {
                return null;
            }

            return null;
        }

        if ($this->removeThumb) {
            return null;
        }

        return StorefrontAssets::url($this->thumb_image);
    }
}
