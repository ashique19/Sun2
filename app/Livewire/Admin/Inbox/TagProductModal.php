<?php

namespace App\Livewire\Admin\Inbox;

use App\Models\Category;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Admin\InboxCatalogSearch;
use App\Services\Channels\ChannelMessageImageMatchService;
use App\Services\Channels\ChannelMessageOrderMapper;
use App\Services\Channels\ChannelOrderDraftService;
use App\Support\AdminAccess;
use App\Support\Fileinfo;
use App\Support\StorefrontAssets;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

class TagProductModal extends Component
{
    use WithFileUploads;

    /** @var array{left: float, top: float, width: float, height: float} */
    private const FULL_FRAME_REGION = ['left' => 0.0, 'top' => 0.0, 'width' => 1.0, 'height' => 1.0];

    public ?int $conversationId = null;

    public ?int $messageId = null;

    public string $mappingMode = 'order';

    public ?string $selectedText = null;

    public string $mappingProductSearch = '';

    public string $mappingProductCategory = '';

    public string $mappingProductStock = '';

    public string $mappingProductPriceMin = '';

    public string $mappingProductPriceMax = '';

    /** @var list<array{id: int, name: string, price: float, sku: ?string, stock_quantity: int, image_url: ?string}> */
    public array $mappingProductSuggestions = [];

    public $mappingCroppedImage = null;

    /** @var list<array{product_id: int, name: string, sku: ?string, price: float, stock_quantity: int, image_url: ?string, match_percent: float}> */
    public array $mappingImageMatches = [];

    public ?string $mappingImageMatchError = null;

    /** @var array{left: float, top: float, width: float, height: float}|null */
    public ?array $mappingCropRegion = null;

    public ?string $error = null;

    public function mount(
        ?int $conversationId = null,
        ?int $messageId = null,
        string $mappingMode = 'order',
        ?string $selectedText = null,
    ): void {
        AdminAccess::ensureStaffAdmin();

        $this->conversationId = $conversationId;
        $this->messageId = $messageId;
        $this->mappingMode = $mappingMode;
        $this->selectedText = $selectedText;

        $message = $this->resolveMessage();
        if (! $message) {
            return;
        }

        $suggestion = app(ChannelMessageOrderMapper::class)->suggest(
            $message,
            ChannelMessageOrderMapper::FIELD_PRODUCT,
            $this->selectedText,
        );

        $this->mappingProductSearch = (string) ($suggestion['value'] ?? '');
        $this->mappingProductSuggestions = $this->enrichProductSuggestions(
            array_map(fn (array $row) => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'price' => (float) $row['price'],
            ], $suggestion['products']),
        );

        if ($this->mappingProductSearch !== '' && $this->mappingProductSuggestions === []) {
            $this->refreshMappingProductSuggestions();
        }

        if ($message->isImageAttachment()) {
            $this->loadStoredImageMatches($message);
        }
    }

    public function close(): void
    {
        $this->dispatch('inbox-tag-product-closed');
    }

    public function updatedMappingProductSearch(): void
    {
        $this->refreshMappingProductSuggestions();
    }

    public function updatedMappingProductCategory(): void
    {
        $this->refreshMappingProductSuggestions();
    }

    public function updatedMappingProductStock(): void
    {
        $this->refreshMappingProductSuggestions();
    }

    public function updatedMappingProductPriceMin(): void
    {
        $this->refreshMappingProductSuggestions();
    }

    public function updatedMappingProductPriceMax(): void
    {
        $this->refreshMappingProductSuggestions();
    }

    public function mappingProductSearchIsActive(): bool
    {
        $term = trim($this->mappingProductSearch);
        $search = app(InboxCatalogSearch::class);

        return mb_strlen($term) >= 2
            || $this->mappingProductCategory !== ''
            || $this->mappingProductStock !== ''
            || $search->normalizedPriceBound($this->mappingProductPriceMin) !== null
            || $search->normalizedPriceBound($this->mappingProductPriceMax) !== null;
    }

    public function refreshMappingProductSuggestions(): void
    {
        if (! $this->mappingProductSearchIsActive()) {
            $this->mappingProductSuggestions = [];

            return;
        }

        $this->mappingProductSuggestions = app(InboxCatalogSearch::class)->mappingSuggestions(
            $this->mappingProductSearch,
            $this->mappingProductCategory,
            $this->mappingProductStock,
            $this->mappingProductPriceMin,
            $this->mappingProductPriceMax,
        );
    }

    public function matchProductFromCroppedImage(ChannelMessageImageMatchService $matches): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->mappingImageMatchError = null;
        $this->mappingImageMatches = [];
        $this->mappingCropRegion = null;

        $this->validate([
            'mappingCroppedImage' => Fileinfo::storedImageRules(10240),
        ]);

        try {
            $bytes = (string) file_get_contents($this->mappingCroppedImage->getRealPath());
            $this->showCropMatches($matches->searchBinary($bytes, self::FULL_FRAME_REGION)['rows']);
        } catch (Throwable $e) {
            $this->mappingImageMatchError = $e->getMessage();
        } finally {
            $this->mappingCroppedImage = null;
        }
    }

    /**
     * @param  array<string, mixed>  $region
     */
    public function matchProductFromCropRegion(array $region, ChannelMessageImageMatchService $matches): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->mappingImageMatchError = null;
        $this->mappingImageMatches = [];
        $this->mappingCropRegion = null;

        $fractions = $this->normalizeCropRegion($region);
        $message = $this->resolveInboundImageMessage();

        if ($fractions === null || $message === null) {
            $this->mappingImageMatchError = 'Select an area of the chat image first.';

            return;
        }

        try {
            $downloaded = $matches->downloadInboundImageBytes($message);
            if ($downloaded === null) {
                $this->mappingImageMatchError = 'Could not load the chat image.';

                return;
            }

            $this->mappingCropRegion = $fractions;
            $this->showCropMatches($matches->searchBinary($downloaded['bytes'], $fractions)['rows']);
        } catch (Throwable $e) {
            $this->mappingImageMatchError = $e->getMessage();
        }
    }

    public function selectMappingImageMatch(int $productId): void
    {
        $this->chooseMappingProduct($productId);
    }

    public function chooseMappingProduct(int $productId): void
    {
        if ($this->mappingMode === 'tag') {
            $this->tagMatchedProduct($productId);

            return;
        }

        $this->applyProductToOrder($productId);
    }

    public function applyUnmatchedProduct(): void
    {
        $this->applyProductToOrder(null);
    }

    public function tagMatchedProduct(int $productId): void
    {
        AdminAccess::ensureStaffAdmin();

        $message = $this->resolveMessage();
        $product = Product::query()
            ->whereKey($productId)
            ->where('is_published', true)
            ->first();

        if (! $message || ! $product) {
            $this->error = 'Message or product not found.';

            return;
        }

        app(ChannelMessageImageMatchService::class)->tag($message, $product, auth()->user(), $this->mappingCropRegion);

        $this->dispatch(
            'inbox-tag-product-completed',
            statusMessage: 'Tagged “'.$product->name.'” on this photo.',
            openOrderPanel: false,
            refreshMatches: true,
        );
    }

    private function applyProductToOrder(?int $productId): void
    {
        AdminAccess::ensureStaffAdmin();

        $conversation = $this->conversationId
            ? ChannelConversation::query()->find($this->conversationId)
            : null;
        $message = $this->resolveMessage();

        if (! $conversation || ! $message) {
            $this->error = 'Conversation or message not found.';

            return;
        }

        try {
            app(ChannelOrderDraftService::class)->applyMessageToField(
                $conversation,
                $message,
                ChannelMessageOrderMapper::FIELD_PRODUCT,
                $productId,
                auth()->id(),
                $this->selectedText,
            );
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->dispatch(
            'inbox-tag-product-completed',
            statusMessage: 'Added to order product.',
            openOrderPanel: true,
            refreshMatches: false,
        );
    }

    private function resolveMessage(): ?ChannelMessage
    {
        if (! $this->conversationId || ! $this->messageId) {
            return null;
        }

        return ChannelMessage::query()
            ->where('channel_conversation_id', $this->conversationId)
            ->whereKey($this->messageId)
            ->first();
    }

    private function resolveInboundImageMessage(): ?ChannelMessage
    {
        $message = $this->resolveMessage();

        if (! $message || $message->direction !== ChannelMessage::DIRECTION_INBOUND || ! $message->isImageAttachment()) {
            return null;
        }

        return $message;
    }

    private function loadStoredImageMatches(ChannelMessage $message): void
    {
        $matches = app(ChannelMessageImageMatchService::class);

        try {
            $rows = $matches->candidateRows($matches->resolve($message), 5, includeAttached: true);
        } catch (Throwable) {
            return;
        }

        if ($rows === []) {
            return;
        }

        $this->mappingImageMatches = $rows;
        $this->mappingImageMatchError = null;
    }

    /**
     * @param  list<array{product_id: int, name: string, sku: ?string, price: float, stock_quantity: int, image_url: ?string, match_percent: float}>  $rows
     */
    private function showCropMatches(array $rows): void
    {
        $this->mappingImageMatches = $rows;
        if ($rows === []) {
            $this->mappingImageMatchError = 'No close catalog match. Try a tighter crop or search by name.';
        }
    }

    /**
     * @param  array<string, mixed>  $region
     * @return array{left: float, top: float, width: float, height: float}|null
     */
    private function normalizeCropRegion(array $region): ?array
    {
        $values = [];
        foreach (['left', 'top', 'width', 'height'] as $key) {
            if (! isset($region[$key]) || ! is_numeric($region[$key])) {
                return null;
            }
            $values[$key] = min(1.0, max(0.0, (float) $region[$key]));
        }

        $values['width'] = min($values['width'], 1.0 - $values['left']);
        $values['height'] = min($values['height'], 1.0 - $values['top']);

        if ($values['width'] < 0.02 || $values['height'] < 0.02) {
            return null;
        }

        return $values;
    }

    /**
     * @param  list<array{id: int, name: string, price: float}>  $rows
     * @return list<array{id: int, name: string, price: float, sku: ?string, stock_quantity: int, image_url: ?string}>
     */
    private function enrichProductSuggestions(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_values(array_unique(array_map(fn (array $row) => (int) $row['id'], $rows)));
        $products = Product::query()
            ->with(['images' => fn ($q) => $q->orderBy('sort_order')->limit(1)])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $enriched = [];
        foreach ($rows as $row) {
            $product = $products->get((int) $row['id']);
            $enriched[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'price' => (float) $row['price'],
                'sku' => $product?->sku,
                'stock_quantity' => (int) ($product?->stock_quantity ?? 0),
                'image_url' => $product ? StorefrontAssets::url($product->primaryImagePath()) : null,
            ];
        }

        return $enriched;
    }

    public function render()
    {
        return view('livewire.admin.inbox.tag-product-modal', [
            'mappingMessage' => $this->resolveMessage(),
            'mappingProductCategories' => Category::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
