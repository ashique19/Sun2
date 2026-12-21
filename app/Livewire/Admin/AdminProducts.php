<?php

namespace App\Livewire\Admin;

use App\Models\AiPromptGroup;
use App\Models\Category;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductTag;
use App\Services\Admin\GeminiClient;
use App\Services\Admin\ProductAiImageGenerator;
use App\Services\Admin\ProductAiVideoGenerator;
use App\Services\Admin\ProductImageService;
use App\Services\Admin\ProductPricedImageService;
use App\Services\Admin\ProductSeoGenerator;
use App\Services\Admin\ProductUnitCostService;
use App\Services\Admin\SharedCartService;
use App\Support\AdminAccess;
use App\Support\AdminProductListFilters;
use App\Support\ProductTagGroups;
use App\Support\StorefrontAssets;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Products')]
#[Layout('components.layouts.admin')]
class AdminProducts extends Component
{
    use WithPagination;

    private const INLINE_FIELDS = ['price', 'price_unit', 'compare_at_price', 'purchase_price', 'commission', 'max_discount', 'stock_quantity'];

    private const PUT_PRICE_BATCH_SIZE = 10;

    #[Url]
    public string $search = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $tag = '';

    #[Url]
    public string $published = '';

    #[Url]
    public string $priceMin = '';

    #[Url]
    public string $priceMax = '';

    /** @var list<int> */
    public array $selected = [];

    public bool $bulkStockOpen = false;

    public string $bulkStockQuantity = '';

    public bool $bulkCategoryOpen = false;

    public string $bulkCategoryId = '';

    public ?int $editingProductId = null;

    public ?string $editingField = null;

    public string $editingValue = '';

    public ?string $message = null;

    public bool $putPriceModalOpen = false;

    /** When true, process selected products and replace existing priced images. */
    public bool $putPriceReplaceExisting = false;

    /** @var list<int> Product IDs still waiting in selected/replace mode. */
    public array $putPricePendingIds = [];

    /** @var list<array{id: int, name: string, price: string, thumb: ?string}> */
    public array $putPriceBatch = [];

    public int $putPriceRemaining = 0;

    public int $putPriceTotalSaved = 0;

    public bool $putPriceRunning = false;

    public ?string $putPriceMessage = null;

    /** @var list<string> */
    public array $putPriceErrors = [];

    /** @var list<int> */
    public array $putPriceSkippedIds = [];

    public bool $bulkAiModalOpen = false;

    public bool $shareCartModalOpen = false;

    /** @var list<array{id: int, name: string, price: string, thumb: ?string}> */
    public array $shareCartRows = [];

    /** @var array<int, int|string> */
    public array $shareCartQuantities = [];

    public bool $bulkAiRunning = false;

    public ?int $bulkAiPromptGroupId = null;

    public ?string $bulkAiMessage = null;

    /** @var list<array{id: int, name: string, thumb: ?string, status: string, message: ?string, steps_saved: int, step_total: int, step_current: int, progress: int}> */
    public array $bulkAiRows = [];

    public bool $bulkVideoModalOpen = false;

    public bool $bulkVideoRunning = false;

    public string $bulkVideoPrompt = '';

    public ?string $bulkVideoMessage = null;

    public ?string $bulkVideoError = null;

    /** @var list<array{id: int, name: string, thumb: ?string, status: string, message: ?string, operation: ?string, api_key_index: int, video_path: ?string, poll_count: int}> */
    public array $bulkVideoRows = [];

    public bool $bulkSeoModalOpen = false;

    public bool $bulkSeoRunning = false;

    public string $bulkSeoScope = 'missing';

    public int $bulkSeoTotal = 0;

    public int $bulkSeoProcessed = 0;

    public int $bulkSeoUpdated = 0;

    public ?string $bulkSeoError = null;

    public ?string $bulkSeoMessage = null;

    /** @var list<int> */
    public array $bulkSeoQueueIds = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function updatedPublished(): void
    {
        $this->resetPage();
    }

    public function updatedPriceMin(): void
    {
        $this->resetPage();
    }

    public function updatedPriceMax(): void
    {
        $this->resetPage();
    }

    public function startInlineEdit(int $productId, string $field, string $value = ''): void
    {
        if (! in_array($field, self::INLINE_FIELDS, true)) {
            return;
        }

        Product::query()->findOrFail($productId);

        $this->editingProductId = $productId;
        $this->editingField = $field;
        $this->editingValue = $value;
        $this->resetValidation();
    }

    public function cancelInlineEdit(): void
    {
        $this->editingProductId = null;
        $this->editingField = null;
        $this->editingValue = '';
        $this->resetValidation();
    }

    public function toggleSelected(int $productId): void
    {
        $productId = (int) $productId;
        if ($productId <= 0) {
            return;
        }

        $this->selected = in_array($productId, $this->selected, true)
            ? array_values(array_diff($this->selected, [$productId]))
            : [...$this->selected, $productId];
    }

    /**
     * @param  list<int|string>  $productIds
     */
    public function toggleSelectPage(array $productIds): void
    {
        $pageIds = array_values(array_unique(array_filter(array_map('intval', $productIds), static fn (int $id): bool => $id > 0)));
        if ($pageIds === []) {
            return;
        }

        $allSelected = count(array_intersect($pageIds, $this->selected)) === count($pageIds);

        if ($allSelected) {
            $this->selected = array_values(array_diff($this->selected, $pageIds));
        } else {
            $this->selected = array_values(array_unique([...$this->selected, ...$pageIds]));
        }
    }

    public function clearSelected(): void
    {
        $this->selected = [];
        $this->closeBulkStock();
        $this->closeBulkCategory();
        $this->closeShareCartModal();
    }

    public function openBulkStock(): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            return;
        }

        $this->closeBulkCategory();
        $this->bulkStockOpen = true;
        $this->bulkStockQuantity = '';
        $this->resetValidation('bulkStockQuantity');
        $this->message = null;
    }

    public function closeBulkStock(): void
    {
        $this->bulkStockOpen = false;
        $this->bulkStockQuantity = '';
        $this->resetValidation('bulkStockQuantity');
    }

    public function applyBulkStock(): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            $this->closeBulkStock();

            return;
        }

        $this->validate([
            'bulkStockQuantity' => ['required', 'integer', 'min:0'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $this->selected)));
        $stock = (int) $this->bulkStockQuantity;

        $updated = Product::query()
            ->whereIn('id', $ids)
            ->update(['stock_quantity' => $stock]);

        $this->selected = [];
        $this->closeBulkStock();
        $this->message = $updated === 1
            ? 'Stock set to '.$stock.' for 1 product.'
            : 'Stock set to '.$stock.' for '.$updated.' products.';
    }

    public function openBulkCategory(): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            return;
        }

        $this->closeBulkStock();
        $this->bulkCategoryOpen = true;
        $this->bulkCategoryId = '';
        $this->resetValidation('bulkCategoryId');
        $this->message = null;
    }

    public function closeBulkCategory(): void
    {
        $this->bulkCategoryOpen = false;
        $this->bulkCategoryId = '';
        $this->resetValidation('bulkCategoryId');
    }

    public function applyBulkCategory(): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            $this->closeBulkCategory();

            return;
        }

        $this->validate([
            'bulkCategoryId' => ['required', 'integer', 'exists:categories,id'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $this->selected)));
        $categoryId = (int) $this->bulkCategoryId;
        $category = Category::query()->findOrFail($categoryId);

        $updated = Product::query()
            ->whereIn('id', $ids)
            ->update(['category_id' => $categoryId]);

        $this->selected = [];
        $this->closeBulkCategory();
        $this->message = $updated === 1
            ? 'Category set to “'.$category->name.'” for 1 product.'
            : 'Category set to “'.$category->name.'” for '.$updated.' products.';
    }

    public function makePost(): mixed
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            return null;
        }

        $ids = array_values(array_unique(array_map('intval', $this->selected)));
        $productsParam = implode(',', $ids);

        return redirect()->route('admin.social-posts.create', ['products' => $productsParam]);
    }

    public function openShareCartModal(): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            return;
        }

        $this->closeBulkCategory();
        $this->closeBulkStock();

        $products = Product::query()
            ->whereIn('id', $this->selected)
            ->where('is_published', true)
            ->with(['images' => fn ($q) => $q->where('is_admin_only', false)->orderByDesc('is_primary')->orderBy('sort_order')->limit(1)])
            ->orderBy('name')
            ->get(['id', 'name', 'price']);

        if ($products->isEmpty()) {
            $this->addError('selected', 'No published products were found in the selection.');

            return;
        }

        $this->shareCartRows = $products
            ->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'price' => number_format((float) $product->price, 0),
                'thumb' => $product->primaryImagePath(),
            ])
            ->values()
            ->all();

        $this->shareCartQuantities = $products
            ->mapWithKeys(fn (Product $product) => [(int) $product->id => 1])
            ->all();

        $this->resetValidation(['shareCartQuantities', 'shareCartQuantities.*']);
        $this->shareCartModalOpen = true;
    }

    public function closeShareCartModal(): void
    {
        $this->shareCartModalOpen = false;
        $this->shareCartRows = [];
        $this->shareCartQuantities = [];
        $this->resetValidation(['shareCartQuantities', 'shareCartQuantities.*']);
    }

    public function confirmShareCart(SharedCartService $sharedCarts): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->shareCartRows === []) {
            $this->closeShareCartModal();

            return;
        }

        $this->validate([
            'shareCartQuantities' => ['required', 'array', 'min:1'],
            'shareCartQuantities.*' => ['required', 'integer', 'min:1', 'max:999'],
        ]);

        $productIds = collect($this->shareCartRows)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $quantities = collect($this->shareCartQuantities)
            ->mapWithKeys(fn ($quantity, $productId) => [(int) $productId => (int) $quantity])
            ->all();

        $share = $sharedCarts->createFromProductIds($productIds, auth()->id(), $quantities);
        $url = route('share.cart', $share->token);

        $this->closeShareCartModal();
        $this->js('window.open('.json_encode($url).', "_blank")');
    }

    public function saveInlineEdit(): void
    {
        if ($this->editingProductId === null || $this->editingField === null) {
            return;
        }

        $field = $this->editingField;

        if (! in_array($field, self::INLINE_FIELDS, true)) {
            $this->cancelInlineEdit();

            return;
        }

        $this->validate([
            'editingValue' => match ($field) {
                'price', 'commission' => ['required', 'numeric', 'min:0'],
                'price_unit' => ['nullable', 'string', 'max:40'],
                'compare_at_price' => ['nullable', 'numeric', 'min:0'],
                'purchase_price', 'max_discount' => ['nullable', 'numeric', 'min:0'],
                'stock_quantity' => ['required', 'integer', 'min:0'],
            },
        ]);

        $product = Product::query()->findOrFail($this->editingProductId);

        if ($field === 'compare_at_price') {
            $compareAtPrice = $this->editingValue === ''
                ? null
                : (int) round((float) $this->editingValue);

            if ($compareAtPrice !== null && $compareAtPrice <= (float) $product->price) {
                $this->addError('editingValue', 'Regular price must be greater than selling price.');

                return;
            }
        }

        $value = match ($field) {
            'price', 'purchase_price', 'commission' => (int) round((float) ($this->editingValue === '' ? 0 : $this->editingValue)),
            'price_unit' => trim($this->editingValue) !== '' ? trim($this->editingValue) : null,
            'compare_at_price' => $this->editingValue === ''
                ? null
                : (int) round((float) $this->editingValue),
            'max_discount' => $this->editingValue === ''
                ? null
                : (int) round((float) $this->editingValue),
            'stock_quantity' => (int) $this->editingValue,
        };

        $product->update([$field => $value]);

        if ($field === 'purchase_price') {
            app(ProductUnitCostService::class)->recalculate($product->fresh());
        }

        $this->cancelInlineEdit();
    }

    public function togglePublished(int $productId): void
    {
        $product = Product::query()->findOrFail($productId);
        $product->update(['is_published' => ! $product->is_published]);
    }

    public function openProductGallery(int $productId): void
    {
        $this->skipRender();

        $product = Product::query()
            ->with(['images' => fn ($q) => $q
                ->where('is_admin_only', false)
                ->orderByDesc('is_primary')
                ->orderBy('sort_order')
                ->orderBy('id')])
            ->find($productId);

        if (! $product) {
            return;
        }

        $imageUrls = $product->images
            ->map(fn ($image) => StorefrontAssets::largestAvailableUrl($image->path) ?? StorefrontAssets::url($image->path))
            ->filter()
            ->values()
            ->all();

        if ($imageUrls === []) {
            return;
        }

        $this->dispatch(
            'open-product-image',
            imageUrl: $imageUrls[0],
            imageUrls: $imageUrls,
            productName: $product->name,
            productUrl: route('admin.products.show', $product),
            linkLabel: 'View product details',
            linkTarget: '',
        );
    }

    public function delete(int $productId, ProductImageService $images): void
    {
        $product = Product::query()->findOrFail($productId);
        $images->deleteProduct($product);
    }

    public function generatePricedImage(int $productId, ProductPricedImageService $pricedImages): void
    {
        $this->message = null;

        try {
            $product = Product::query()->findOrFail($productId);
            $pricedImages->generate($product);
            $this->message = 'Priced image created for “'.$product->name.'”.';
        } catch (\Throwable $e) {
            $this->addError('pricedImage', $e->getMessage());
        }
    }

    public function openPutPriceModal(): void
    {
        $this->putPriceModalOpen = true;
        $this->putPriceMessage = null;
        $this->putPriceErrors = [];
        $this->putPriceSkippedIds = [];
        $this->putPriceTotalSaved = 0;
        $this->putPriceRunning = false;
        // Always process a fixed ID list and replace existing priced images:
        // checkbox selection when present, otherwise every product matching the list filters.
        $this->putPriceReplaceExisting = true;
        $this->putPricePendingIds = $this->putPriceTargetIds();
        $this->refreshPutPriceBatch();
        $this->js('document.body.classList.add("overflow-hidden")');
    }

    public function closePutPriceModal(): void
    {
        $this->putPriceModalOpen = false;
        $this->putPriceBatch = [];
        $this->putPriceRemaining = 0;
        $this->putPriceTotalSaved = 0;
        $this->putPriceRunning = false;
        $this->putPriceReplaceExisting = false;
        $this->putPricePendingIds = [];
        $this->putPriceMessage = null;
        $this->putPriceErrors = [];
        $this->putPriceSkippedIds = [];
        $this->js('document.body.classList.remove("overflow-hidden")');
    }

    public function applyPutPriceBatch(ProductPricedImageService $pricedImages): void
    {
        if (! $this->putPriceModalOpen || $this->putPriceBatch === []) {
            $this->putPriceRunning = false;

            return;
        }

        $this->putPriceRunning = true;
        $this->putPriceErrors = [];
        $saved = 0;
        $batchIds = [];

        foreach ($this->putPriceBatch as $row) {
            $batchIds[] = $row['id'];
            $product = Product::query()->find($row['id']);

            if (! $product) {
                continue;
            }

            try {
                $sourcePath = $product->primaryImagePath();

                if (! $sourcePath) {
                    throw new \RuntimeException('A primary product image is required first.');
                }

                $layout = $pricedImages->autoFillLayout(
                    public_path(ltrim($sourcePath, '/')),
                    $product,
                );
                $pricedImages->generate($product, $layout);
                $saved++;
            } catch (\Throwable $e) {
                $this->putPriceSkippedIds[] = $product->id;
                $this->putPriceErrors[] = $product->name.': '.$e->getMessage();
            }
        }

        $this->putPricePendingIds = array_values(array_diff($this->putPricePendingIds, $batchIds));
        $this->putPriceTotalSaved += $saved;
        $this->refreshPutPriceBatch();

        if ($this->putPriceBatch === []) {
            $this->putPriceRunning = false;
            $this->putPriceMessage = $this->putPriceCompletionMessage();

            return;
        }

        $this->putPriceMessage = $this->putPriceProgressMessage();

        // Keep going through the next 10 without another click.
        if (app()->runningUnitTests()) {
            $this->applyPutPriceBatch($pricedImages);

            return;
        }

        $this->js('setTimeout(() => $wire.applyPutPriceBatch(), 50)');
    }

    /**
     * Product IDs for Put price: checkbox selection, or all rows matching list filters.
     *
     * @return list<int>
     */
    private function putPriceTargetIds(): array
    {
        $query = Product::query()->whereHas('images');

        if ($this->selected !== []) {
            $query->whereIn('id', array_values(array_unique(array_map('intval', $this->selected))));
        } else {
            $this->listFilters()->apply($query);
        }

        return $query
            ->orderByDesc('id')
            ->pluck('id')
            ->all();
    }

    private function putPriceCompletionMessage(): string
    {
        return $this->putPriceTotalSaved === 1
            ? 'Saved 1 priced image for the selection.'
            : 'Saved '.$this->putPriceTotalSaved.' priced images for the selection.';
    }

    private function putPriceProgressMessage(): string
    {
        return 'Saved '.$this->putPriceTotalSaved.'. '
            .$this->putPriceRemaining.' selected left…';
    }

    private function refreshPutPriceBatch(): void
    {
        $pendingIds = array_values(array_diff($this->putPricePendingIds, $this->putPriceSkippedIds));
        $this->putPricePendingIds = $pendingIds;
        $this->putPriceRemaining = count($pendingIds);

        $batchIds = array_slice($pendingIds, 0, self::PUT_PRICE_BATCH_SIZE);

        if ($batchIds === []) {
            $this->putPriceBatch = [];

            return;
        }

        $products = Product::query()
            ->whereIn('id', $batchIds)
            ->with(['images' => fn ($q) => $q->where('is_admin_only', false)->orderBy('sort_order')->limit(1)])
            ->get()
            ->keyBy('id');

        $this->putPriceBatch = collect($batchIds)
            ->map(fn (int $id) => $products->get($id))
            ->filter()
            ->map(fn (Product $product) => $this->putPriceBatchRow($product))
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, name: string, price: string, thumb: ?string}
     */
    private function putPriceBatchRow(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'price' => number_format((float) $product->price, 0),
            'thumb' => $product->images->first()?->path,
        ];
    }

    public function openBulkAiGenerateModal(): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            $this->message = 'Select at least one product first.';

            return;
        }

        $this->closeBulkStock();
        $this->closeBulkCategory();
        $this->bulkAiModalOpen = true;
        $this->bulkAiRunning = false;
        $this->bulkAiPromptGroupId = null;
        $this->bulkAiMessage = null;
        $this->bulkAiRows = [];
        $this->resetValidation('bulkAiPromptGroupId');
        $this->message = null;
    }

    public function closeBulkAiGenerateModal(): void
    {
        if ($this->bulkAiRunning) {
            return;
        }

        $this->bulkAiModalOpen = false;
        $this->bulkAiRunning = false;
        $this->bulkAiPromptGroupId = null;
        $this->bulkAiMessage = null;
        $this->bulkAiRows = [];
        $this->resetValidation('bulkAiPromptGroupId');
    }

    public function startBulkAiGenerate(GeminiClient $gemini, ProductAiImageGenerator $generator): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->bulkAiModalOpen || $this->bulkAiRunning) {
            return;
        }

        if (! $gemini->isConfigured()) {
            $this->bulkAiMessage = 'Gemini API key is not configured (GEMINI_API_KEY).';

            return;
        }

        $this->validate([
            'bulkAiPromptGroupId' => ['required', 'integer', 'exists:ai_prompt_groups,id'],
        ], [], [
            'bulkAiPromptGroupId' => 'AI prompt sequence',
        ]);

        $group = AiPromptGroup::query()
            ->with(['prompts' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->findOrFail((int) $this->bulkAiPromptGroupId);

        $steps = $generator->normalizeSteps($group->stepTexts());

        if ($steps === []) {
            $this->addError('bulkAiPromptGroupId', 'This sequence has no usable prompt steps.');

            return;
        }

        $ids = array_values(array_unique(array_map('intval', $this->selected)));

        if ($ids === []) {
            $this->bulkAiMessage = 'Select at least one product first.';

            return;
        }

        $products = Product::query()
            ->with(['images' => fn ($q) => $q->where('is_admin_only', false)->orderByDesc('is_primary')->orderBy('sort_order')->limit(1)])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $this->bulkAiRows = [];

        foreach ($ids as $id) {
            $product = $products->get($id);

            if (! $product) {
                continue;
            }

            $this->bulkAiRows[] = [
                'id' => $product->id,
                'name' => $product->name,
                'thumb' => $product->images->first()?->path,
                'status' => 'pending',
                'message' => null,
                'steps_saved' => 0,
                'step_total' => count($steps),
                'step_current' => 0,
                'progress' => 0,
            ];
        }

        if ($this->bulkAiRows === []) {
            $this->bulkAiMessage = 'No selected products found.';

            return;
        }

        $this->bulkAiRunning = true;
        $this->bulkAiMessage = 'Running “'.$group->name.'” on '.count($this->bulkAiRows).' product(s)…';
        $this->queueNextBulkAiTick();
    }

    public function processNextBulkAiGenerate(ProductAiImageGenerator $generator): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->bulkAiModalOpen || ! $this->bulkAiRunning) {
            return;
        }

        $group = AiPromptGroup::query()
            ->with(['prompts' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->find((int) $this->bulkAiPromptGroupId);

        if (! $group) {
            $this->bulkAiRunning = false;
            $this->bulkAiMessage = 'The selected AI prompt sequence was removed.';

            return;
        }

        $steps = $generator->normalizeSteps($group->stepTexts());
        $activeIndex = null;

        foreach ($this->bulkAiRows as $index => $row) {
            if (($row['status'] ?? '') === 'generating') {
                $activeIndex = $index;
                break;
            }
        }

        if ($activeIndex === null) {
            foreach ($this->bulkAiRows as $index => $row) {
                if (($row['status'] ?? '') === 'pending') {
                    $activeIndex = $index;
                    break;
                }
            }
        }

        if ($activeIndex === null) {
            $this->finishBulkAiRun();

            return;
        }

        $row = $this->bulkAiRows[$activeIndex];
        $productId = (int) $row['id'];
        $product = Product::query()->with('images')->find($productId);

        if (! $product) {
            $this->bulkAiRows[$activeIndex] = $this->bulkAiRowFailed($row, 'Product was deleted.');
            $this->queueOrFinishBulkAi();

            return;
        }

        // First tick for this product: prepare source and paint progress before the long Gemini call.
        if (($row['status'] ?? '') === 'pending') {
            $prepared = $generator->prepareWorkingInput($product);

            if (($prepared['ok'] ?? false) !== true) {
                $this->bulkAiRows[$activeIndex] = $this->bulkAiRowFailed(
                    $row,
                    (string) ($prepared['error'] ?? 'Could not prepare source image.'),
                );
                $generator->forgetWorkingInput($product);
                $this->queueOrFinishBulkAi();

                return;
            }

            $stepTotal = max(1, count($steps));
            $this->bulkAiRows[$activeIndex] = [
                ...$row,
                'status' => 'generating',
                'step_total' => $stepTotal,
                'step_current' => 0,
                'steps_saved' => 0,
                'progress' => 4,
                'message' => 'Step 1 of '.$stepTotal.'…',
            ];

            $this->queueNextBulkAiTick();

            return;
        }

        $stepTotal = max(1, (int) ($row['step_total'] ?? count($steps)));
        $stepIndex = (int) ($row['step_current'] ?? 0);

        $result = $generator->generateStep($product, $steps, $stepIndex);

        if (($result['ok'] ?? false) !== true) {
            $generator->forgetWorkingInput($product);
            $this->bulkAiRows[$activeIndex] = $this->bulkAiRowFailed(
                $row,
                (string) ($result['error'] ?? 'AI generation failed.'),
            );
            $this->queueOrFinishBulkAi();

            return;
        }

        $stepsSaved = (int) ($row['steps_saved'] ?? 0) + 1;
        $nextStepIndex = $stepIndex + 1;
        $progress = (int) round(($nextStepIndex / $stepTotal) * 100);

        if ($nextStepIndex >= $stepTotal) {
            $generator->forgetWorkingInput($product);
            $this->bulkAiRows[$activeIndex] = [
                ...$row,
                'status' => 'success',
                'step_current' => $stepTotal,
                'steps_saved' => $stepsSaved,
                'progress' => 100,
                'message' => $stepsSaved === 1
                    ? 'Saved 1 admin-only image'
                    : "Saved {$stepsSaved} admin-only images",
            ];
            $this->selected = array_values(array_diff($this->selected, [$productId]));
            $this->queueOrFinishBulkAi();

            return;
        }

        $this->bulkAiRows[$activeIndex] = [
            ...$row,
            'status' => 'generating',
            'step_current' => $nextStepIndex,
            'steps_saved' => $stepsSaved,
            'progress' => max(4, $progress),
            'message' => 'Step '.($nextStepIndex + 1).' of '.$stepTotal.'…',
        ];

        $this->queueNextBulkAiTick();
    }

    /**
     * @param  array{id: int, name: string, thumb: ?string, status: string, message: ?string, steps_saved: int, step_total: int, step_current: int, progress: int}  $row
     * @return array{id: int, name: string, thumb: ?string, status: string, message: ?string, steps_saved: int, step_total: int, step_current: int, progress: int}
     */
    private function bulkAiRowFailed(array $row, string $message): array
    {
        return [
            ...$row,
            'status' => 'failed',
            'message' => $message,
            'progress' => (int) ($row['progress'] ?? 0),
        ];
    }

    private function queueOrFinishBulkAi(): void
    {
        $hasMore = collect($this->bulkAiRows)->contains(
            fn (array $row) => in_array($row['status'] ?? '', ['pending', 'generating'], true),
        );

        if ($hasMore) {
            $this->queueNextBulkAiTick();

            return;
        }

        $this->finishBulkAiRun();
    }

    private function queueNextBulkAiTick(): void
    {
        // Unit tests drive ticks explicitly so intermediate progress can be asserted.
        if (app()->runningUnitTests()) {
            return;
        }

        $this->js('setTimeout(() => $wire.processNextBulkAiGenerate(), 50)');
    }

    private function finishBulkAiRun(): void
    {
        $this->bulkAiRunning = false;
        $success = collect($this->bulkAiRows)->where('status', 'success')->count();
        $failed = collect($this->bulkAiRows)->where('status', 'failed')->count();
        $this->bulkAiMessage = "Finished. {$success} succeeded, {$failed} failed.";
        $this->message = $this->bulkAiMessage;
    }

    public function openBulkVideoModal(): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $this->selected))));
        if ($ids === []) {
            $this->message = 'Select at least one product first.';

            return;
        }

        $products = Product::query()
            ->with(['images', 'category'])
            ->whereIn('id', $ids)
            ->orderByDesc('id')
            ->get();

        if ($products->isEmpty()) {
            $this->message = 'No selected products found.';

            return;
        }

        $generator = app(ProductAiVideoGenerator::class);
        $categoryPrompts = $products
            ->map(fn (Product $product): string => trim((string) ($product->category?->video_prompt ?? '')))
            ->filter()
            ->unique()
            ->values();

        $this->bulkVideoPrompt = $categoryPrompts->count() === 1
            ? (string) $categoryPrompts->first()
            : ProductAiVideoGenerator::DEFAULT_PROMPT;

        $this->bulkVideoRows = [];
        foreach ($products as $product) {
            $primary = $product->catalogImagesExcludingPriced()->first();
            $this->bulkVideoRows[] = [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'thumb' => $primary ? StorefrontAssets::url($primary->path) : null,
                'status' => 'queued',
                'message' => null,
                'operation' => null,
                'api_key_index' => 0,
                'video_path' => $product->video_path ? asset(ltrim((string) $product->video_path, '/')) : null,
                'poll_count' => 0,
            ];
        }

        $this->bulkVideoModalOpen = true;
        $this->bulkVideoRunning = false;
        $this->bulkVideoMessage = null;
        $this->bulkVideoError = $generator->isConfigured() ? null : 'Gemini API key is not configured (GEMINI_API_KEY).';
    }

    public function closeBulkVideoModal(): void
    {
        $this->bulkVideoRunning = false;
        $this->bulkVideoModalOpen = false;
        $this->bulkVideoMessage = null;
        $this->bulkVideoError = null;
        $this->bulkVideoRows = [];
    }

    public function stopBulkVideo(): void
    {
        $this->bulkVideoRunning = false;
        $this->bulkVideoMessage = 'Stopped by user.';
    }

    public function startBulkVideo(): void
    {
        if (! $this->bulkVideoModalOpen || $this->bulkVideoRunning) {
            return;
        }

        $generator = app(ProductAiVideoGenerator::class);
        if (! $generator->isConfigured()) {
            $this->bulkVideoError = 'Gemini API key is not configured (GEMINI_API_KEY).';

            return;
        }

        if ($this->bulkVideoRows === []) {
            $this->bulkVideoError = 'No selected products found.';

            return;
        }

        $this->bulkVideoError = null;
        $this->bulkVideoRunning = true;
        $this->bulkVideoMessage = 'Starting video generation for '.count($this->bulkVideoRows).' product(s)…';

        $this->stepBulkVideo();
    }

    public function stepBulkVideo(): void
    {
        if (! $this->bulkVideoModalOpen || ! $this->bulkVideoRunning) {
            return;
        }

        $generator = app(ProductAiVideoGenerator::class);

        // 1. Poll any currently running operation first
        foreach ($this->bulkVideoRows as $index => $row) {
            if ($row['status'] !== 'polling') {
                continue;
            }

            $product = Product::query()->find((int) $row['id']);
            if (! $product || ! is_string($row['operation']) || $row['operation'] === '') {
                $this->failBulkVideoRow($index, 'Product or operation is missing.');

                return;
            }

            try {
                $poll = $generator->pollAndSave($product, $row['operation'], (int) ($row['api_key_index'] ?? 0));
            } catch (\Throwable $e) {
                $this->failBulkVideoRow($index, $e->getMessage());

                return;
            }

            if (! $poll['done']) {
                $pollCount = (int) ($row['poll_count'] ?? 0) + 1;
                $this->bulkVideoRows[$index]['poll_count'] = $pollCount;
                $this->bulkVideoRows[$index]['message'] = 'Generating video… (~'.($pollCount * 4).'s)';

                return;
            }

            if ($poll['error'] !== null) {
                $this->failBulkVideoRow($index, $poll['error']);

                return;
            }

            $this->bulkVideoRows[$index]['status'] = 'success';
            $this->bulkVideoRows[$index]['message'] = 'Saved';
            $this->bulkVideoRows[$index]['video_path'] = $poll['video_path']
                ? asset(ltrim((string) $poll['video_path'], '/'))
                : null;
            $this->bulkVideoRows[$index]['operation'] = null;

            $this->startNextQueuedBulkVideo($generator);

            return;
        }

        // 2. Otherwise start the next queued product
        $this->startNextQueuedBulkVideo($generator);
    }

    public function deleteGeneratedVideo(int $productId): void
    {
        $product = Product::query()->find($productId);
        if ($product) {
            app(ProductAiVideoGenerator::class)->deleteVideo($product);
        }

        foreach ($this->bulkVideoRows as $index => $row) {
            if ((int) $row['id'] === $productId) {
                $this->bulkVideoRows[$index]['video_path'] = null;
                if ($row['status'] === 'success') {
                    $this->bulkVideoRows[$index]['status'] = 'queued';
                    $this->bulkVideoRows[$index]['message'] = 'Deleted';
                }
            }
        }
    }

    private function startNextQueuedBulkVideo(ProductAiVideoGenerator $generator): void
    {
        $nextIndex = null;
        foreach ($this->bulkVideoRows as $index => $row) {
            if ($row['status'] === 'queued') {
                $nextIndex = $index;
                break;
            }
        }

        if ($nextIndex === null) {
            $this->bulkVideoRunning = false;
            $doneCount = collect($this->bulkVideoRows)->where('status', 'success')->count();
            $this->bulkVideoMessage = "Finished. {$doneCount} video(s) generated.";
            $this->message = $this->bulkVideoMessage;

            return;
        }

        $row = $this->bulkVideoRows[$nextIndex];
        $product = Product::query()->with(['images', 'category'])->find((int) $row['id']);
        if (! $product) {
            $this->failBulkVideoRow($nextIndex, 'Product was deleted.');

            return;
        }

        try {
            $started = $generator->startForProduct($product, $this->bulkVideoPrompt);
        } catch (\Throwable $e) {
            $this->failBulkVideoRow($nextIndex, $e->getMessage());

            return;
        }

        $this->bulkVideoRows[$nextIndex]['status'] = 'polling';
        $this->bulkVideoRows[$nextIndex]['operation'] = $started['operation'];
        $this->bulkVideoRows[$nextIndex]['api_key_index'] = $started['api_key_index'];
        $this->bulkVideoRows[$nextIndex]['poll_count'] = 0;
        $this->bulkVideoRows[$nextIndex]['message'] = 'Generating via '.$started['model'].'…';
        $this->bulkVideoMessage = 'Generating video for “'.$product->name.'”…';
    }

    private function failBulkVideoRow(int $index, string $error): void
    {
        $this->bulkVideoRows[$index]['status'] = 'failed';
        $this->bulkVideoRows[$index]['message'] = $error;
        $this->bulkVideoRows[$index]['operation'] = null;
        $this->bulkVideoRunning = false;
        $this->bulkVideoError = $error;
        $this->bulkVideoMessage = 'Stopped due to error.';
    }

    public function openBulkSeoModal(): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->bulkSeoScope = $this->selected !== [] ? 'selected' : 'missing';
        $this->bulkSeoRunning = false;
        $this->bulkSeoError = app(ProductSeoGenerator::class)->isConfigured()
            ? null
            : 'Gemini API key is not configured (GEMINI_API_KEY).';
        $this->bulkSeoMessage = null;
        $this->bulkSeoQueueIds = [];
        $this->bulkSeoProcessed = 0;
        $this->bulkSeoUpdated = 0;
        $this->bulkSeoTotal = count($this->resolveBulkSeoIds($this->bulkSeoScope));
        $this->bulkSeoModalOpen = true;
    }

    public function updatedBulkSeoScope(string $value): void
    {
        if ($this->bulkSeoRunning) {
            return;
        }

        $this->bulkSeoTotal = count($this->resolveBulkSeoIds($value));
    }

    public function closeBulkSeoModal(): void
    {
        $this->bulkSeoRunning = false;
        $this->bulkSeoModalOpen = false;
        $this->bulkSeoError = null;
        $this->bulkSeoMessage = null;
        $this->bulkSeoQueueIds = [];
    }

    public function stopBulkSeo(): void
    {
        $this->bulkSeoRunning = false;
        $this->bulkSeoMessage = "Stopped. {$this->bulkSeoUpdated} updated out of {$this->bulkSeoTotal}.";
    }

    /**
     * @return array{ok: bool, total: int, processed: int, updated: int, done: bool, error: ?string}
     */
    public function startBulkSeo(): array
    {
        AdminAccess::ensureStaffAdmin();
        $this->skipRender();

        if (! $this->bulkSeoModalOpen || $this->bulkSeoRunning) {
            return [
                'ok' => false,
                'total' => $this->bulkSeoTotal,
                'processed' => $this->bulkSeoProcessed,
                'updated' => $this->bulkSeoUpdated,
                'done' => true,
                'error' => null,
            ];
        }

        if (! app(ProductSeoGenerator::class)->isConfigured()) {
            $this->bulkSeoError = 'Gemini API key is not configured (GEMINI_API_KEY).';

            return [
                'ok' => false,
                'total' => 0,
                'processed' => 0,
                'updated' => 0,
                'done' => true,
                'error' => $this->bulkSeoError,
            ];
        }

        $ids = $this->resolveBulkSeoIds($this->bulkSeoScope);
        if ($ids === []) {
            $this->bulkSeoError = 'No products match this scope.';

            return [
                'ok' => false,
                'total' => 0,
                'processed' => 0,
                'updated' => 0,
                'done' => true,
                'error' => $this->bulkSeoError,
            ];
        }

        $this->bulkSeoQueueIds = $ids;
        $this->bulkSeoTotal = count($ids);
        $this->bulkSeoProcessed = 0;
        $this->bulkSeoUpdated = 0;
        $this->bulkSeoError = null;
        $this->bulkSeoRunning = true;

        return $this->stepBulkSeo();
    }

    /**
     * @return array{ok: bool, total: int, processed: int, updated: int, done: bool, error: ?string}
     */
    public function stepBulkSeo(): array
    {
        $this->skipRender();

        if (! $this->bulkSeoModalOpen || ! $this->bulkSeoRunning) {
            return [
                'ok' => false,
                'total' => $this->bulkSeoTotal,
                'processed' => $this->bulkSeoProcessed,
                'updated' => $this->bulkSeoUpdated,
                'done' => true,
                'error' => $this->bulkSeoError,
            ];
        }

        if ($this->bulkSeoQueueIds === []) {
            $this->bulkSeoRunning = false;
            $this->bulkSeoMessage = "Finished! Updated SEO for {$this->bulkSeoUpdated} product(s).";

            return [
                'ok' => true,
                'total' => $this->bulkSeoTotal,
                'processed' => $this->bulkSeoProcessed,
                'updated' => $this->bulkSeoUpdated,
                'done' => true,
                'error' => null,
            ];
        }

        $nextId = (int) array_shift($this->bulkSeoQueueIds);
        $product = Product::query()->with(['category:id,name', 'tags:id,name'])->find($nextId);

        if (! $product) {
            $this->bulkSeoProcessed++;
            $done = $this->bulkSeoQueueIds === [];
            if ($done) {
                $this->bulkSeoRunning = false;
                $this->bulkSeoMessage = "Finished! Updated SEO for {$this->bulkSeoUpdated} product(s).";
            }

            return [
                'ok' => true,
                'total' => $this->bulkSeoTotal,
                'processed' => $this->bulkSeoProcessed,
                'updated' => $this->bulkSeoUpdated,
                'done' => $done,
                'error' => null,
            ];
        }

        try {
            $generated = app(ProductSeoGenerator::class)->generate($product);
        } catch (\Throwable $e) {
            $this->bulkSeoRunning = false;
            $this->bulkSeoError = $e->getMessage();

            return [
                'ok' => false,
                'total' => $this->bulkSeoTotal,
                'processed' => $this->bulkSeoProcessed,
                'updated' => $this->bulkSeoUpdated,
                'done' => true,
                'error' => $this->bulkSeoError,
            ];
        }

        $product->forceFill([
            'meta_title' => $generated['meta_title'],
            'meta_description' => $generated['meta_description'],
        ])->save();

        $this->bulkSeoProcessed++;
        $this->bulkSeoUpdated++;

        $done = $this->bulkSeoQueueIds === [];
        if ($done) {
            $this->bulkSeoRunning = false;
            $this->bulkSeoMessage = "Finished! Updated SEO for {$this->bulkSeoUpdated} product(s).";
        }

        return [
            'ok' => true,
            'total' => $this->bulkSeoTotal,
            'processed' => $this->bulkSeoProcessed,
            'updated' => $this->bulkSeoUpdated,
            'done' => $done,
            'error' => null,
        ];
    }

    /**
     * @return list<int>
     */
    private function resolveBulkSeoIds(string $scope): array
    {
        if ($scope === 'selected') {
            return array_values(array_unique(array_filter(
                array_map('intval', $this->selected),
                static fn (int $id): bool => $id > 0
            )));
        }

        return Product::query()
            ->where(function ($q): void {
                $q->whereNull('meta_title')
                    ->orWhere('meta_title', '')
                    ->orWhereNull('meta_description')
                    ->orWhere('meta_description', '');
            })
            ->orderByDesc('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function setPrimaryMaterial(int $productId, ?int $materialId): void
    {
        $product = Product::query()->with('materials')->findOrFail($productId);

        if ($materialId === null || $materialId <= 0) {
            $product->materials()->detach();
        } else {
            $material = Material::query()->findOrFail($materialId);
            $sync = [];

            foreach ($product->materials as $existing) {
                if ((int) $existing->id === (int) $material->id) {
                    continue;
                }
                $sync[$existing->id] = [
                    'quantity' => (float) ($existing->pivot->quantity ?? 1),
                    'is_primary' => false,
                ];
            }

            $existingTarget = $product->materials->firstWhere('id', $material->id);
            $sync[$material->id] = [
                'quantity' => (float) ($existingTarget?->pivot->quantity ?? 1),
                'is_primary' => true,
            ];

            $product->materials()->sync($sync);
        }

        app(ProductUnitCostService::class)->recalculate($product->fresh());
    }

    public function toggleProductTag(int $productId, int $tagId): void
    {
        $product = Product::query()->findOrFail($productId);
        $product->tags()->toggle([$tagId]);
    }

    public function render()
    {
        $filters = $this->listFilters();
        $filters->remember();

        $products = $filters->apply(
            Product::query()->with([
                'category:id,name',
                'materials:id,name',
                'tags:id,group,name',
                'images' => fn ($q) => $q->where('is_admin_only', false)->orderBy('sort_order')->limit(1),
            ])
        )
            ->when($this->tag !== '', fn ($q) => $q->whereHas('tags', fn ($t) => $t->where('product_tags.id', (int) $this->tag)))
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->paginate(50);

        $aiPromptGroups = $this->bulkAiModalOpen
            ? AiPromptGroup::query()
                ->withCount('prompts')
                ->with(['prompts' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
            : collect();

        $allTags = ProductTag::query()
            ->active()
            ->orderBy('group')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'group', 'name']);

        return view('livewire.admin.admin-products', [
            'products' => $products,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'materials' => Material::query()->orderBy('name')->get(['id', 'name']),
            'tagGroups' => ProductTagGroups::all(),
            'tagsByGroup' => $allTags->groupBy('group'),
            'aiPromptGroups' => $aiPromptGroups,
            'geminiConfigured' => app(GeminiClient::class)->isConfigured(),
        ]);
    }

    private function listFilters(): AdminProductListFilters
    {
        return AdminProductListFilters::fromArray([
            'search' => $this->search,
            'category' => $this->category,
            'published' => $this->published,
            'priceMin' => $this->priceMin,
            'priceMax' => $this->priceMax,
        ]);
    }
}
