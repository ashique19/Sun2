<?php

namespace App\Livewire\Admin\Inbox;

use App\Jobs\SendInboxProductPickerReplyJob;
use App\Models\Category;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Admin\InboxCatalogSearch;
use App\Services\Admin\InboxPricedImageSender;
use App\Services\Channels\ChannelReplyService;
use App\Support\AdminAccess;
use Livewire\Component;

class SendProductModal extends Component
{
    public ?int $conversationId = null;

    public ?int $replyToMessageId = null;

    public ?int $pricedSendMessageId = null;

    public string $parentWireId = '';

    public string $pricedSendSearch = '';

    public string $pricedSendCategory = '';

    public string $pricedSendPriceMin = '';

    public string $pricedSendPriceMax = '';

    /** @var list<array{id: int, name: string, price: float, sku: ?string, category: ?string, image_url: ?string, has_priced_image: bool}> */
    public array $pricedSendResults = [];

    public bool $pricedSendHasMore = false;

    public ?string $error = null;

    public ?string $statusMessage = null;

    public function mount(
        ?int $conversationId = null,
        ?int $replyToMessageId = null,
        ?int $pricedSendMessageId = null,
        string $parentWireId = '',
    ): void {
        AdminAccess::ensureStaffAdmin();

        $this->conversationId = $conversationId;
        $this->replyToMessageId = $replyToMessageId;
        $this->pricedSendMessageId = $pricedSendMessageId;
        $this->parentWireId = $parentWireId;

        $this->refreshPricedSendResults();
    }

    public function updatedPricedSendSearch(): void
    {
        $this->refreshPricedSendResults();
    }

    public function updatedPricedSendCategory(): void
    {
        $this->refreshPricedSendResults();
    }

    public function updatedPricedSendPriceMin(): void
    {
        $this->refreshPricedSendResults();
    }

    public function updatedPricedSendPriceMax(): void
    {
        $this->refreshPricedSendResults();
    }

    public function close(): void
    {
        $this->dispatch('inbox-product-picker-closed');
    }

    public function loadMorePricedSendResults(): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->pricedSendHasMore) {
            return;
        }

        $this->refreshPricedSendResults(append: true);
    }

    public function sendPricedProductImage(int $productId, InboxPricedImageSender $sender): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        $context = $this->resolveContext();
        if ($context === null) {
            return;
        }

        [$conversation, $replyTo] = $context;

        $product = Product::query()->find($productId);
        if (! $product) {
            $this->error = 'Product not found.';

            return;
        }

        $result = $sender->send($conversation, $product, $replyTo, auth()->id());

        if (! ($result['ok'] ?? false)) {
            $this->error = $result['error'] ?? 'Failed to send priced image.';

            return;
        }

        $this->statusMessage = 'Priced image sent.';
    }

    public function sendProductPickerAlbumImages(int $productId, ChannelReplyService $replies): void
    {
        $context = $this->beginProductSend($productId, withImages: true);
        if ($context === null) {
            return;
        }

        [$conversation, $product, $replyTo] = $context;
        if ($product->images->isEmpty() && $product->primaryImagePath() === null) {
            $this->error = 'This product has no images to send.';

            return;
        }

        $conversation->markRead(auth()->id());
        SendInboxProductPickerReplyJob::dispatchNowAfterResponse(
            SendInboxProductPickerReplyJob::ACTION_ALBUM,
            (int) $conversation->id,
            (int) $product->id,
            $replyTo?->id,
        );
        $this->statusMessage = 'Queued product images to send.';
    }

    public function sendProductPickerLink(int $productId, ChannelReplyService $replies): void
    {
        $context = $this->beginProductSend($productId);
        if ($context === null) {
            return;
        }

        [$conversation, $product, $replyTo] = $context;
        $conversation->markRead(auth()->id());
        SendInboxProductPickerReplyJob::dispatchNowAfterResponse(
            SendInboxProductPickerReplyJob::ACTION_LINK,
            (int) $conversation->id,
            (int) $product->id,
            $replyTo?->id,
        );
        $this->statusMessage = 'Queued product link to send.';
    }

    public function sendProductPickerPrice(int $productId, ChannelReplyService $replies): void
    {
        $context = $this->beginProductSend($productId);
        if ($context === null) {
            return;
        }

        [$conversation, $product, $replyTo] = $context;
        $conversation->markRead(auth()->id());
        SendInboxProductPickerReplyJob::dispatchNowAfterResponse(
            SendInboxProductPickerReplyJob::ACTION_PRICE,
            (int) $conversation->id,
            (int) $product->id,
            $replyTo?->id,
        );
        $this->statusMessage = 'Queued price reply to send.';
    }

    public function sendProductPickerCategoryLink(int $categoryId, ChannelReplyService $replies): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        $context = $this->resolveContext();
        if ($context === null) {
            return;
        }

        [$conversation, $replyTo] = $context;

        $category = Category::query()
            ->whereKey($categoryId)
            ->where('is_active', true)
            ->first();

        if (! $category) {
            $this->error = 'Category not found.';

            return;
        }

        $conversation->markRead(auth()->id());
        SendInboxProductPickerReplyJob::dispatchNowAfterResponse(
            SendInboxProductPickerReplyJob::ACTION_CATEGORY_LINK,
            (int) $conversation->id,
            (int) $category->id,
            $replyTo?->id,
        );
        $this->statusMessage = 'Queued category link to send.';
    }

    /**
     * @return array{0: ChannelConversation, 1: Product, 2: ?ChannelMessage}|null
     */
    private function beginProductSend(int $productId, bool $withImages = false): ?array
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        $context = $this->resolveContext();
        if ($context === null) {
            return null;
        }

        [$conversation, $replyTo] = $context;

        $product = $withImages
            ? Product::query()->with(['images' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])->find($productId)
            : Product::query()->find($productId);

        if (! $product) {
            $this->error = 'Product not found.';

            return null;
        }

        return [$conversation, $product, $replyTo];
    }

    /**
     * @return array{0: ChannelConversation, 1: ?ChannelMessage}|null
     */
    private function resolveContext(): ?array
    {
        $conversation = $this->conversationId
            ? ChannelConversation::query()->find($this->conversationId)
            : null;

        if (! $conversation) {
            $this->error = 'Conversation not found.';

            return null;
        }

        $replyTo = null;
        $targetMessageId = $this->pricedSendMessageId ?: $this->replyToMessageId;
        if ($targetMessageId) {
            $replyTo = ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->whereKey($targetMessageId)
                ->first();
        }

        return [$conversation, $replyTo];
    }

    private function refreshPricedSendResults(bool $append = false): void
    {
        $page = app(InboxCatalogSearch::class)->pickerPage(
            $this->pricedSendSearch,
            $this->pricedSendCategory,
            $this->pricedSendPriceMin,
            $this->pricedSendPriceMax,
            InboxCatalogSearch::PICKER_PAGE_SIZE,
            $append ? count($this->pricedSendResults) : 0,
        );

        $this->pricedSendResults = $append
            ? array_values(array_merge($this->pricedSendResults, $page['rows']))
            : $page['rows'];
        $this->pricedSendHasMore = $page['hasMore'];
    }

    public function render()
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'thumb_image']);

        return view('livewire.admin.inbox.send-product-modal', [
            'pricedSendCategories' => $categories,
        ]);
    }
}
