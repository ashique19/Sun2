<?php

namespace App\Livewire\Admin\Concerns;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Admin\InboxPricedImageSender;
use App\Services\Admin\InboxProductReplyService;
use App\Services\Channels\ChannelMessageImageMatchService;
use App\Services\Channels\ChannelReplyService;
use App\Services\Channels\InboxQuickReplyMatcher;
use App\Support\AdminAccess;
use Livewire\Attributes\On;

trait ManagesInboxProductPicker
{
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
    }

    #[On('inbox-product-picker-closed')]
    public function closePricedImageSend(): void
    {
        $this->composerProductPickerOpen = false;
        $this->pricedSendMessageId = null;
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
}
