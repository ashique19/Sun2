<?php

namespace App\Livewire\Admin\Concerns;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Admin\InboxCustomerInvoiceImageService;
use App\Services\Admin\InboxRecentOrders;
use App\Services\Channels\ChannelMessageImageMatchService;
use App\Services\Channels\ChannelMessageOrderMapper;
use App\Services\Channels\ChannelOrderDraftService;
use App\Services\Channels\ChannelReplyService;
use App\Support\AdminAccess;
use App\Support\PublicImageUpload;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Livewire\Attributes\On;
use Throwable;

trait ManagesInboxOrderMapping
{
    public function toggleOrderPanel(ChannelOrderDraftService $drafts): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->selectedConversationId) {
            return;
        }

        $this->orderPanelOpen = ! $this->orderPanelOpen;

        if ($this->orderPanelOpen) {
            $conversation = ChannelConversation::query()->find($this->selectedConversationId);
            if ($conversation) {
                $drafts->ensureDraftForConversation($conversation, auth()->id());
            }
        }
    }

    public function openMessageMapMenu(int $messageId, ?string $selectedText = null): void
    {
        if (! $this->selectedConversationId) {
            return;
        }

        $exists = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->whereKey($messageId)
            ->exists();

        if (! $exists) {
            return;
        }

        $selectedText = trim((string) $selectedText);

        $this->mappingMessageId = $messageId;
        $this->mappingSelectedText = $selectedText !== '' ? $selectedText : null;
        $this->mappingField = null;
        $this->mappingMode = 'order';
        $this->taggingQuickReplyMessageId = null;
        $this->error = null;
    }

    #[On('inbox-tag-product-closed')]
    public function closeMessageMapMenu(): void
    {
        $this->mappingMessageId = null;
        $this->mappingSelectedText = null;
        $this->mappingField = null;
        $this->mappingMode = 'order';
    }

    #[On('inbox-tag-product-completed')]
    public function completeTagProductModal(
        string $statusMessage,
        bool $openOrderPanel = false,
        bool $refreshMatches = false,
    ): void {
        if ($refreshMatches) {
            $this->syncInboundImageMatchState();
        }
        if ($openOrderPanel) {
            $this->orderPanelOpen = true;
        }
        $this->statusMessage = $statusMessage;
        $this->error = null;
        $this->closeMessageMapMenu();
    }

    /**
     * Search icon on inbound photos: find and tag a catalog product on the message.
     */
    public function openTagProductOnImage(int $messageId, ChannelMessageOrderMapper $mapper): void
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
        $this->closePricedImageSend();
        $this->openMessageMapMenu($message->id);
        $this->mappingMode = 'tag';
        $this->beginMapField(ChannelMessageOrderMapper::FIELD_PRODUCT, $mapper);
    }

    /** @deprecated Use openTagProductOnImage for inbound photos. */
    public function beginMapProductFromMessage(int $messageId, ChannelMessageOrderMapper $mapper): void
    {
        $this->openTagProductOnImage($messageId, $mapper);
    }

    public function beginMapField(string $field, ChannelMessageOrderMapper $mapper, ?string $selectedText = null): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->selectedConversationId || ! $this->mappingMessageId) {
            return;
        }

        if ($selectedText !== null && trim($selectedText) !== '') {
            $this->mappingSelectedText = trim($selectedText);
        }

        try {
            $field = $mapper->normalizeField($field);
        } catch (InvalidArgumentException) {
            $this->error = 'Unknown order field.';

            return;
        }

        $message = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->whereKey($this->mappingMessageId)
            ->first();

        if (! $message) {
            $this->error = 'Message not found.';

            return;
        }

        $this->mappingField = $field;

        if ($field === ChannelMessageOrderMapper::FIELD_PRODUCT) {
            return;
        }

        $this->applyMapField($field);
    }

    public function applyMapField(string $field, ?int $productId = null): void
    {
        AdminAccess::ensureStaffAdmin();

        $drafts = app(ChannelOrderDraftService::class);
        $mapper = app(ChannelMessageOrderMapper::class);

        if (! $this->selectedConversationId || ! $this->mappingMessageId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);
        $message = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->whereKey($this->mappingMessageId)
            ->first();

        if (! $conversation || ! $message) {
            $this->error = 'Conversation or message not found.';

            return;
        }

        try {
            $field = $mapper->normalizeField($field);
            $drafts->applyMessageToField(
                $conversation,
                $message,
                $field,
                $productId,
                auth()->id(),
                $this->mappingSelectedText,
            );
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->orderPanelOpen = true;
        $this->statusMessage = 'Added to order '.$field.'.';
        $this->error = null;
        $this->closeMessageMapMenu();
    }

    /**
     * One-click confirm of a suggested product under an inbound photo.
     */
    public function tagSuggestedProduct(int $messageId, int $productId): void
    {
        AdminAccess::ensureStaffAdmin();

        $message = $this->inboundImageMessage($messageId);
        $product = Product::query()->published()->whereKey($productId)->first();

        if (! $message || ! $product) {
            $this->error = 'Message or product not found.';

            return;
        }

        $this->ensureConversationSelected((int) $message->channel_conversation_id);
        app(ChannelMessageImageMatchService::class)->tag($message, $product, auth()->user());
        $this->syncInboundImageMatchState();

        $this->statusMessage = 'Tagged “'.$product->name.'” on this photo.';
        $this->error = null;
    }

    /**
     * "Not this": reject the attached product for this photo, then open the product picker.
     */
    public function rejectMatchedProduct(int $messageId, ChannelMessageOrderMapper $mapper): void
    {
        AdminAccess::ensureStaffAdmin();

        $message = $this->inboundImageMessage($messageId);
        if (! $message) {
            return;
        }

        app(ChannelMessageImageMatchService::class)->reject($message);
        $this->syncInboundImageMatchState();

        $this->openTagProductOnImage($messageId, $mapper);
    }

    /**
     * Staff "Retry" on a photo whose match failed or never finished.
     */
    public function retryInboundImageMatch(int $messageId): void
    {
        AdminAccess::ensureStaffAdmin();

        $message = $this->inboundImageMessage($messageId);
        if (! $message) {
            return;
        }

        app(ChannelMessageImageMatchService::class)->resetForRetry($message);
        $this->syncInboundImageMatchState();
    }

    /**
     * Add the tagged product from an inbound image to the conversation order draft.
     */
    public function addMatchedProductToOrder(int $messageId): void
    {
        AdminAccess::ensureStaffAdmin();

        $message = $this->inboundImageMessage($messageId);
        $productId = (int) ($message?->matched_product_id ?? 0);

        if (! $message || $productId <= 0) {
            $this->error = 'No product tagged on this image.';

            return;
        }

        $this->ensureConversationSelected((int) $message->channel_conversation_id);
        $this->mappingMessageId = $message->id;
        $this->mappingMode = 'order';
        $this->applyMapField(ChannelMessageOrderMapper::FIELD_PRODUCT, $productId);
    }

    /**
     * Clear the catalog product tag from an inbound image.
     */
    public function clearMatchedProduct(int $messageId): void
    {
        AdminAccess::ensureStaffAdmin();

        $message = $this->inboundImageMessage($messageId);
        if (! $message) {
            return;
        }

        app(ChannelMessageImageMatchService::class)->reject($message);
        $this->syncInboundImageMatchState();

        $this->statusMessage = 'Product tag cleared.';
        $this->error = null;
    }

    public function fillOrderConfirmMessage(int $orderId): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->selectedConversationId) {
            return;
        }

        $conversation = ChannelConversation::query()
            ->with(['draftOrder:id,phone', 'user:id,phone'])
            ->find($this->selectedConversationId);

        if (! $conversation) {
            return;
        }

        $orders = app(InboxRecentOrders::class);
        $order = $orders->findForConversation($conversation, $orderId);
        if (! $order) {
            $this->error = 'That order is not in this conversation’s last 7 days.';

            return;
        }

        $this->replyText = $orders->confirmMessage($order);
        $this->error = null;
    }

    public function openCustomerInvoicePreview(int $orderId): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        if (! $this->selectedConversationId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);
        if (! $conversation) {
            return;
        }

        $order = app(InboxRecentOrders::class)->findForConversation($conversation, $orderId);
        if (! $order) {
            $this->error = 'That order is not in this conversation’s last 7 days.';

            return;
        }

        try {
            $path = app(InboxCustomerInvoiceImageService::class)->render($order);
        } catch (Throwable $e) {
            Log::warning('Inbox customer invoice preview failed.', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);
            $this->error = 'Could not build the customer invoice image.';

            return;
        }

        $this->customerInvoicePreviewOrderId = $order->id;
        $this->customerInvoicePreviewPath = $path;
    }

    #[On('inbox-invoice-preview-closed')]
    public function closeCustomerInvoicePreview(): void
    {
        $this->customerInvoicePreviewOrderId = null;
        $this->customerInvoicePreviewPath = null;
    }

    #[On('inbox-invoice-preview-send')]
    public function sendCustomerInvoiceImage(ChannelReplyService $replies): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        if (! $this->selectedConversationId || ! $this->customerInvoicePreviewOrderId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);
        if (! $conversation) {
            $this->error = 'Conversation not found.';

            return;
        }

        $order = app(InboxRecentOrders::class)->findForConversation(
            $conversation,
            $this->customerInvoicePreviewOrderId,
        );
        if (! $order) {
            $this->error = 'That order is not in this conversation’s last 7 days.';
            $this->closeCustomerInvoicePreview();

            return;
        }

        try {
            $path = $this->customerInvoicePreviewPath
                ?: app(InboxCustomerInvoiceImageService::class)->render($order);
            $upload = PublicImageUpload::fromRelativePath($path);
        } catch (Throwable $e) {
            Log::warning('Inbox customer invoice send failed to load image.', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);
            $this->error = 'Could not load the customer invoice image.';

            return;
        }

        $result = $replies->sendImage($conversation, $upload, '');

        if (! $result['ok']) {
            $this->error = $result['error'] ?? 'Failed to send customer invoice.';

            return;
        }

        $this->markConversationRead($conversation, $replies);
        $this->closeCustomerInvoicePreview();
        $this->statusMessage = 'Customer invoice sent.';
    }

    public function declineConversationDraft(ChannelReplyService $replies): void
    {
        AdminAccess::ensureStaffAdmin();

        $conversation = $this->selectedConversationId
            ? ChannelConversation::query()->with('draftOrder')->find($this->selectedConversationId)
            : null;
        $draft = $conversation?->draftOrder;

        if (! $conversation || ! $draft || ! $draft->isAiDraft()) {
            $this->error = 'No AI draft order found to decline.';

            return;
        }

        $result = $replies->sendText(
            $conversation,
            'দুঃখিত, উচ্চ রিটার্ন রেটের কারণে আপনার অর্ডার নিতে পারছি না। অনুগ্রহ করে অন্য কোথাও খুঁজে দেখুন।',
        );

        if (! ($result['ok'] ?? false)) {
            $this->error = (string) ($result['error'] ?? 'Failed to send decline message.');

            return;
        }

        $draft->update(['status' => 'cancelled']);
        $conversation->update(['draft_order_id' => null]);
        $this->statusMessage = 'Decline message sent and draft cancelled.';
    }

    public function confirmConversationDraft(ChannelOrderDraftService $drafts): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->selectedConversationId) {
            return;
        }

        $conversation = ChannelConversation::query()
            ->with('draftOrder.items')
            ->find($this->selectedConversationId);

        $draft = $conversation?->draftOrder;
        if (! $draft || ! $draft->isAiDraft()) {
            $this->error = 'No draft order is ready on this conversation.';

            return;
        }

        try {
            $drafts->confirm($draft, auth()->id());
            $this->orderPanelOpen = false;
            $this->statusMessage = 'Draft confirmed and moved to New.';
            $this->error = null;
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function resetOrderMapping(): void
    {
        $this->orderPanelOpen = false;
        $this->mappingMessageId = null;
        $this->mappingField = null;
        $this->taggingQuickReplyMessageId = null;
    }
}
