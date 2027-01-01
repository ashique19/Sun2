<?php

namespace App\Livewire\Admin\Concerns;

use App\Jobs\SendInboxProductPickerReplyJob;
use App\Models\Category;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Admin\InboxCatalogSearch;
use App\Services\Admin\InboxPricedImageSender;
use App\Services\Admin\InboxProductReplyService;
use App\Services\Channels\ChannelReplyService;
use App\Support\AdminAccess;

trait ManagesInboxProductPicker
{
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

    public function openPricedImageSend(int $messageId): void
    {
        AdminAccess::ensureStaffAdmin();
        $this->error = null;
        $this->statusMessage = null;

        $message = $this->inboundImageMessage($messageId);
        if (! $message) {
            $this->error = 'Image message not found.';

            return;
        }

        $this->ensureConversationSelected((int) $message->channel_conversation_id);
        $this->closeImageEdit();
        $this->composerProductPickerOpen = false;
        $this->pricedSendMessageId = $message->id;
        $this->resetPricedSendFilters(refresh: true);
    }

    public function openComposerProductPicker(): void
    {
        AdminAccess::ensureStaffAdmin();
        $this->error = null;
        $this->statusMessage = null;

        if (! $this->selectedConversationId) {
            $this->error = 'Select a conversation first.';

            return;
        }

        $this->closeImageEdit();
        $this->pricedSendMessageId = null;
        $this->composerProductPickerOpen = true;
        $this->resetPricedSendFilters(refresh: true);
    }

    public function closePricedImageSend(): void
    {
        $this->composerProductPickerOpen = false;
        $this->pricedSendMessageId = null;
        $this->resetPricedSendFilters();
    }

    /**
     * Re-read persisted photo matches after the browser queue finished one or more
     * (matching itself runs in parallel HTTP requests, not in this component).
     */
    public function refreshInboundImageMatches(): void
    {
        AdminAccess::ensureStaffAdmin();

        $beforeState = $this->inboundImageMatchState;
        $beforeNotices = $this->imageMatchNotices;

        $this->syncInboundImageMatchState();

        if ($this->inboundImageMatchState === $beforeState && $this->imageMatchNotices === $beforeNotices) {
            $this->skipRender();
        }
    }

    /**
     * Send the tagged (or auto-matched) catalog product as a priced image reply.
     */
    public function sendPricedImageFromMatch(
        int $messageId,
        InboxPricedImageSender $sender,
    ): void {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        $message = $this->inboundImageMessage($messageId);
        $productId = $this->matchedProductIdForMessage($messageId, $message);

        if (! $message || $productId <= 0) {
            $this->error = 'No product tagged on this image.';

            return;
        }

        $product = Product::query()->whereKey($productId)->first();
        if (! $product) {
            $this->error = 'Tagged product not found.';

            return;
        }

        $conversation = ChannelConversation::query()->find((int) $message->channel_conversation_id);
        if (! $conversation) {
            $this->error = 'Conversation not found.';

            return;
        }

        $this->ensureConversationSelected((int) $conversation->id);

        $result = $sender->send($conversation, $product, $message, auth()->id());

        if (! ($result['ok'] ?? false)) {
            $this->error = $result['error'] ?? 'Failed to send priced image.';

            return;
        }

        $this->statusMessage = 'Priced image sent.';
    }

    /**
     * One-tap send of priced catalog images for every unreplied inbound photo
     * whose match is strictly above 84%.
     */
    public function sendUnrepliedPricedImages(
        InboxPricedImageSender $sender,
        ChannelMessageImageMatchService $matches,
    ): void {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        if (! $this->selectedConversationId) {
            $this->error = 'Conversation not found.';

            return;
        }

        $conversation = ChannelConversation::query()
            ->with('messages')
            ->find($this->selectedConversationId);

        if (! $conversation) {
            $this->error = 'Conversation not found.';

            return;
        }

        $this->ensureConversationSelected((int) $conversation->id);

        $targets = app(InboxQuickReplyMatcher::class)->bulkPricedImageTargets($conversation, $matches);
        if ($targets === []) {
            $this->error = 'No high-confidence product photos to send.';

            return;
        }

        $sent = 0;
        $failed = 0;
        $lastError = null;
        foreach ($targets as $target) {
            $message = $conversation->messages->firstWhere('id', $target['message_id']);
            $product = Product::query()->whereKey($target['product_id'])->first();
            if (! $message instanceof ChannelMessage || ! $product) {
                $failed++;

                continue;
            }

            $result = $sender->send($conversation, $product, $message, auth()->id());
            if ($result['ok'] ?? false) {
                $sent++;
            } else {
                $failed++;
                $lastError = $result['error'] ?? 'Failed to send priced image.';
            }
        }

        if ($sent === 0) {
            $this->error = $lastError ?? 'Failed to send priced images.';

            return;
        }

        $this->statusMessage = $sent === 1
            ? 'Priced image sent.'
            : $sent.' priced images sent.';

        if ($failed > 0 && $lastError !== null) {
            $this->error = $lastError;
        }
    }

    /**
     * Reply to the inbound photo with the tagged product's selling price as text.
     */
    public function sendMatchedProductPriceReply(int $messageId, ChannelReplyService $replies, InboxProductReplyService $productReplies): void
    {
        $context = $this->resolveTaggedProductContext($messageId);
        if ($context === null) {
            return;
        }

        [$conversation, $product, $message] = $context;
        $result = $productReplies->sendPrice($conversation, $product, $message);
        $this->finishProductReply($result, $conversation, $replies, 'Price reply sent.');
    }

    /**
     * Send every catalog (non-priced) image for the tagged product.
     */
    public function sendMatchedProductAlbumImages(int $messageId, ChannelReplyService $replies, InboxProductReplyService $productReplies): void
    {
        $context = $this->resolveTaggedProductContext($messageId, withImages: true);
        if ($context === null) {
            return;
        }

        [$conversation, $product, $message] = $context;
        $result = $productReplies->sendAlbum($conversation, $product, $message);
        $this->finishProductReply(
            $result,
            $conversation,
            $replies,
            $this->albumSentStatus((int) ($result['sent'] ?? 0)),
        );
    }

    /**
     * Send the storefront URL for the tagged product.
     */
    public function sendMatchedProductLink(int $messageId, ChannelReplyService $replies, InboxProductReplyService $productReplies): void
    {
        $context = $this->resolveTaggedProductContext($messageId);
        if ($context === null) {
            return;
        }

        [$conversation, $product, $message] = $context;
        $result = $productReplies->sendLink($conversation, $product, $message);
        $this->finishProductReply($result, $conversation, $replies, 'Product link sent.');
    }

    public function sendPricedProductImage(
        int $productId,
        InboxPricedImageSender $sender,
    ): void {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        if (! $this->isProductPickerOpen()) {
            return;
        }

        $context = $this->resolveProductPickerContext();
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
        $context = $this->beginProductPickerSend($productId, withImages: true);
        if ($context === null) {
            return;
        }

        [$conversation, $product, $replyTo] = $context;
        if ($product->images->isEmpty() && $product->primaryImagePath() === null) {
            $this->error = 'This product has no images to send.';

            return;
        }

        $this->markConversationRead($conversation, $replies);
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
        $context = $this->beginProductPickerSend($productId);
        if ($context === null) {
            return;
        }

        [$conversation, $product, $replyTo] = $context;
        $this->markConversationRead($conversation, $replies);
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
        $context = $this->beginProductPickerSend($productId);
        if ($context === null) {
            return;
        }

        [$conversation, $product, $replyTo] = $context;
        $this->markConversationRead($conversation, $replies);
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

        if (! $this->isProductPickerOpen()) {
            return;
        }

        $context = $this->resolveProductPickerContext();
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

        $this->markConversationRead($conversation, $replies);
        SendInboxProductPickerReplyJob::dispatchNowAfterResponse(
            SendInboxProductPickerReplyJob::ACTION_CATEGORY_LINK,
            (int) $conversation->id,
            (int) $category->id,
            $replyTo?->id,
        );
        $this->statusMessage = 'Queued category link to send.';
    }

    public function loadMorePricedSendResults(): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->pricedSendHasMore) {
            return;
        }

        $this->refreshPricedSendResults(append: true);
    }

    private function beginProductPickerSend(int $productId, bool $withImages = false): ?array
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        if (! $this->isProductPickerOpen()) {
            return null;
        }

        $context = $this->resolveProductPickerContext();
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
     * @param  array{ok?: bool, error?: ?string, sent?: int}  $result
     */
    private function finishProductReply(
        array $result,
        ChannelConversation $conversation,
        ChannelReplyService $replies,
        string $successMessage,
        bool $closePicker = false,
    ): void {
        if (! ($result['ok'] ?? false)) {
            $this->error = $result['error'] ?? 'Failed to send product reply.';

            return;
        }

        $this->markConversationRead($conversation, $replies);

        if ($closePicker) {
            $this->closePricedImageSend();
        }

        $this->statusMessage = $successMessage;
    }

    private function albumSentStatus(int $sent): string
    {
        return $sent === 1
            ? 'Sent 1 product image.'
            : 'Sent '.$sent.' product images.';
    }

    private function refreshPricedSendResults(bool $append = false): void
    {
        if (! $this->isProductPickerOpen()) {
            $this->pricedSendResults = [];
            $this->pricedSendHasMore = false;

            return;
        }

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

    private function isProductPickerOpen(): bool
    {
        return $this->composerProductPickerOpen || $this->pricedSendMessageId !== null;
    }

    /**
     * @return array{0: ChannelConversation, 1: ?ChannelMessage}|null
     */
    private function resolveProductPickerContext(): ?array
    {
        if ($this->pricedSendMessageId) {
            $replyTo = $this->inboundImageMessage($this->pricedSendMessageId);
            if (! $replyTo) {
                $this->error = 'Image message not found.';
                $this->closePricedImageSend();

                return null;
            }

            $this->ensureConversationSelected((int) $replyTo->channel_conversation_id);
        }

        $conversation = $this->selectedConversationId
            ? ChannelConversation::query()->find($this->selectedConversationId)
            : null;

        if (! $conversation) {
            $this->error = 'Conversation not found.';

            return null;
        }

        $replyTo = null;
        if ($this->pricedSendMessageId) {
            $replyTo = $this->inboundImageMessage($this->pricedSendMessageId);
        } elseif ($this->replyToMessageId) {
            $replyTo = ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->whereKey($this->replyToMessageId)
                ->first();
        }

        return [$conversation, $replyTo];
    }
}
