<?php

namespace App\Livewire\Admin\Concerns;

use App\Jobs\SendInboxProductPickerReplyJob;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Order;
use App\Services\Channels\ChannelReplyService;
use App\Services\Channels\DeliveryFailureFollowUpService;
use App\Services\Channels\InboxAutoReplyContextGate;
use App\Services\Couriers\CourierTrackingService;
use App\Support\AdminAccess;
use App\Support\Fileinfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

trait ManagesInboxComposer
{
    public string $replyText = '';

    public ?int $replyToMessageId = null;

    /**
     * Composer image attachments (multi-select).
     *
     * @var array<int, TemporaryUploadedFile>
     */
    public array $replyImages = [];

    /**
     * Outbound reply staged for a background Graph send so the composer stays responsive.
     */
    public string $pendingReplyText = '';

    /**
     * @var array<int, TemporaryUploadedFile>
     */
    public array $pendingReplyImages = [];

    public ?int $pendingReplyToMessageId = null;

    public bool $outboundSending = false;

    /** Conversation the in-flight composer send belongs to. */
    public ?int $pendingOutboundConversationId = null;

    /**
     * Additional text messages queued while an outbound reply is still sending.
     *
     * @var list<array{id: string, conversation_id: int, text: string, reply_to_message_id: ?int}>
     */
    public array $queuedOutbound = [];

    /**
     * Last composer Graph send that failed, kept in-thread until Retry or Remove.
     */
    public string $failedReplyText = '';

    /**
     * @var array<int, TemporaryUploadedFile>
     */
    public array $failedReplyImages = [];

    public ?int $failedReplyToMessageId = null;

    public bool $outboundFailed = false;

    public ?int $failedOutboundConversationId = null;

    public ?string $failedOutboundError = null;

    public bool $sendAsOrderUpdate = false;

    public function sendDeliveryFailedNotification(): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        if (! $this->selectedConversationId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);
        if (! $conversation) {
            $this->error = 'Conversation not found.';

            return;
        }

        $order = Order::query()
            ->where('channel_conversation_id', $conversation->id)
            ->orderByRaw("CASE WHEN status = 'dispatched' THEN 0 ELSE 1 END")
            ->latest('dispatch_date')
            ->latest('id')
            ->with(['channelConversation', 'courier'])
            ->first();

        if (! $order) {
            $this->error = 'No linked order found for this conversation.';

            return;
        }

        $service = app(DeliveryFailureFollowUpService::class);
        $liveText = null;

        try {
            $liveText = app(CourierTrackingService::class)
                ->fetchAndRecordLiveStatus($order, false);
        } catch (Throwable) {
            $liveText = null;
        }

        $result = $service->notify($order, $liveText, manual: true);

        if (! $result['ok']) {
            $this->error = $result['reason'] ?: 'Could not send delivery failed notification.';

            return;
        }

        $this->statusMessage = 'Delivery failed notification sent.';
    }

    public function sendReply(?int $targetConversationId = null): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        $conversationId = $targetConversationId ?: $this->selectedConversationId;
        if (! $conversationId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($conversationId);

        if (! $conversation) {
            $this->error = 'Conversation not found.';

            return;
        }

        $this->validate([
            'replyText' => ['nullable', 'string', 'max:2000'],
            'replyImages' => ['nullable', 'array', 'max:10'],
            'replyImages.*' => Fileinfo::storedImageItemRules(5120, allowGif: true),
            'replyToMessageId' => ['nullable', 'integer'],
        ]);

        $images = array_values(array_filter(
            $this->replyImages,
            fn ($file) => $file instanceof TemporaryUploadedFile || $file instanceof UploadedFile,
        ));

        if (trim($this->replyText) === '' && $images === []) {
            $this->error = 'Reply text or image is required.';

            return;
        }

        if ($this->replyToMessageId) {
            $replyToExists = ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->whereKey($this->replyToMessageId)
                ->exists();

            if (! $replyToExists) {
                $this->error = 'The message you are replying to was not found.';

                return;
            }
        }

        if ($this->outboundSending) {
            if ($images !== []) {
                $this->error = 'Please wait for the current message to finish before sending images.';

                return;
            }

            if ((int) $this->pendingOutboundConversationId === (int) $conversation->id
                && trim($this->replyText) === trim($this->pendingReplyText)) {
                $this->resetComposer();
                $this->keepComposerFocused();

                return;
            }

            $this->queuedOutbound[] = [
                'id' => (string) Str::uuid(),
                'conversation_id' => (int) $conversation->id,
                'text' => $this->replyText,
                'reply_to_message_id' => $this->replyToMessageId,
            ];
            $this->resetComposer();
            $this->keepComposerFocused();

            return;
        }

        if (! app()->runningUnitTests() && $images === []) {
            $conversationId = (int) $conversation->id;
            $text = $this->replyText;
            $replyToId = $this->replyToMessageId ? (int) $this->replyToMessageId : null;
            $forceOrderUpdate = $this->sendAsOrderUpdate && ! $conversation->isWithinMessagingWindow();
            $staffUserId = auth()->id();

            $this->sendAsOrderUpdate = false;
            $this->resetComposer();
            $this->keepComposerFocused();
            $conversation->markRead($staffUserId);
            SendInboxProductPickerReplyJob::incrementPending($conversationId);

            dispatch(function () use ($conversationId, $text, $replyToId, $forceOrderUpdate): void {
                try {
                    $dedupKey = 'inbox:outbound-dedup:'.$conversationId.':'.md5(trim($text));
                    if (! Cache::add($dedupKey, true, now()->addSeconds(15))) {
                        return;
                    }

                    $conv = ChannelConversation::query()->find($conversationId);
                    if (! $conv) {
                        Cache::forget($dedupKey);

                        return;
                    }

                    $replyTo = $replyToId !== null
                        ? ChannelMessage::query()
                            ->where('channel_conversation_id', $conv->id)
                            ->find($replyToId)
                        : null;

                    $result = app(ChannelReplyService::class)->sendText(
                        $conv,
                        $text,
                        $forceOrderUpdate,
                        $replyTo,
                    );

                    if (! ($result['ok'] ?? false)) {
                        Cache::forget($dedupKey);
                        self::storeBackgroundSendFailure(
                            $conversationId,
                            $text,
                            $replyToId,
                            (string) ($result['error'] ?? 'Failed to send message.'),
                        );

                        return;
                    }

                    InboxAutoReplyContextGate::markHumanReplied($conversationId);
                } catch (Throwable $e) {
                    self::storeBackgroundSendFailure(
                        $conversationId,
                        $text,
                        $replyToId,
                        $e->getMessage() ?: 'Failed to send message.',
                    );
                } finally {
                    SendInboxProductPickerReplyJob::decrementPending($conversationId);
                }
            })->afterResponse();

            return;
        }

        // Clear the composer immediately; Graph Send API runs in a follow-up request.
        $this->pendingReplyText = $this->replyText;
        $this->pendingReplyImages = $images;
        $this->pendingReplyToMessageId = $this->replyToMessageId;
        $this->pendingOutboundConversationId = (int) $conversation->id;
        $this->outboundSending = true;
        $this->resetComposer();
        $this->dispatchPendingOutboundFlush();
    }

    /**
     * Complete a staged composer send against Messenger (background Livewire request).
     */
    public function flushPendingOutbound(ChannelReplyService $replies): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->outboundSending) {
            return;
        }

        $conversationId = $this->pendingOutboundConversationId;
        if (! $conversationId) {
            $this->failPendingOutbound('Conversation not found.');

            return;
        }

        $conversation = ChannelConversation::query()->find($conversationId);

        if (! $conversation) {
            $this->failPendingOutbound('Conversation not found.');

            return;
        }

        $replyTo = null;
        if ($this->pendingReplyToMessageId) {
            $replyTo = ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->whereKey($this->pendingReplyToMessageId)
                ->first();

            if (! $replyTo) {
                $this->failPendingOutbound('The message you are replying to was not found.');

                return;
            }
        }

        $forceOrderUpdate = $this->sendAsOrderUpdate && ! $conversation->isWithinMessagingWindow();

        if ($this->pendingReplyImages !== []) {
            $caption = $this->pendingReplyText;
            $images = array_values($this->pendingReplyImages);

            foreach ($images as $index => $image) {
                $result = $replies->sendImage(
                    $conversation,
                    $image,
                    $index === 0 ? $caption : '',
                    $forceOrderUpdate,
                    $index === 0 ? $replyTo : null,
                );

                if (! ($result['ok'] ?? false)) {
                    $this->pendingReplyImages = array_slice($images, $index);
                    if ($index > 0) {
                        $this->pendingReplyText = '';
                    }
                    $this->failPendingOutbound($result['error'] ?? 'Failed to send reply.');

                    return;
                }
            }
        } else {
            $dedupKey = 'inbox:outbound-dedup:'.$conversation->id.':'.md5(trim($this->pendingReplyText));
            if (! Cache::add($dedupKey, true, now()->addSeconds(15))) {
                $this->sendAsOrderUpdate = false;
                $this->clearPendingOutbound();

                return;
            }

            $result = $replies->sendText(
                $conversation,
                $this->pendingReplyText,
                $forceOrderUpdate,
                $replyTo,
            );

            if (! ($result['ok'] ?? false)) {
                Cache::forget($dedupKey);
                $this->failPendingOutbound($result['error'] ?? 'Failed to send reply.');

                return;
            }
        }

        InboxAutoReplyContextGate::markHumanReplied((int) $conversation->id);
        $this->sendAsOrderUpdate = false;
        $this->clearPendingOutbound();
        $this->markConversationRead($conversation, $replies);

        $this->statusMessage = 'Reply sent.';
        $isStillViewingSameThread = (int) ($this->selectedConversationId ?? 0) === (int) $conversation->id;
        if ($isStillViewingSameThread) {
            $this->keepComposerFocused();
        } else {
            $this->skipRender();
        }

        $this->startNextQueuedOutbound();
    }

    public function removeQueuedOutbound(string $id): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->queuedOutbound = array_values(array_filter(
            $this->queuedOutbound,
            fn (array $item): bool => (string) ($item['id'] ?? '') !== $id,
        ));
    }

    /**
     * @return list<array{id: string, conversation_id: int, text: string, reply_to_message_id: ?int}>
     */
    public function queuedOutboundForOpenThread(): array
    {
        if (! $this->selectedConversationId) {
            return [];
        }

        $openId = (int) $this->selectedConversationId;

        return array_values(array_filter(
            $this->queuedOutbound,
            fn (array $item): bool => (int) ($item['conversation_id'] ?? 0) === $openId,
        ));
    }

    public static function backgroundFailedCacheKey(int $conversationId): string
    {
        return 'inbox:failed-bg-sends:'.$conversationId;
    }

    public static function storeBackgroundSendFailure(int $conversationId, string $text, ?int $replyToMessageId, string $error): void
    {
        $key = self::backgroundFailedCacheKey($conversationId);
        $items = Cache::get($key, []);
        if (! is_array($items)) {
            $items = [];
        }

        $items[] = [
            'id' => (string) Str::uuid(),
            'text' => $text,
            'reply_to_message_id' => $replyToMessageId,
            'error' => $error,
        ];

        Cache::put($key, array_slice($items, -5), now()->addMinutes(15));
    }

    /**
     * @return list<array{id: string, text: string, reply_to_message_id: ?int, error: string}>
     */
    public function backgroundFailedSendsForOpenThread(): array
    {
        if (! $this->selectedConversationId) {
            return [];
        }

        $items = Cache::get(self::backgroundFailedCacheKey((int) $this->selectedConversationId), []);

        return is_array($items) ? array_values($items) : [];
    }

    public function dismissBackgroundFailedSend(string $id): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->selectedConversationId) {
            return;
        }

        $key = self::backgroundFailedCacheKey((int) $this->selectedConversationId);
        $items = array_values(array_filter(
            $this->backgroundFailedSendsForOpenThread(),
            fn (array $item): bool => (string) ($item['id'] ?? '') !== $id,
        ));

        if ($items === []) {
            Cache::forget($key);
        } else {
            Cache::put($key, $items, now()->addMinutes(15));
        }
    }

    public function retryBackgroundFailedSend(string $id): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->selectedConversationId) {
            return;
        }

        $found = null;
        foreach ($this->backgroundFailedSendsForOpenThread() as $item) {
            if ((string) ($item['id'] ?? '') === $id) {
                $found = $item;
                break;
            }
        }

        $this->dismissBackgroundFailedSend($id);

        if ($found === null) {
            return;
        }

        $this->replyText = (string) ($found['text'] ?? '');
        $this->replyToMessageId = isset($found['reply_to_message_id']) ? (int) $found['reply_to_message_id'] : null;
        $this->sendReply((int) $this->selectedConversationId);
    }

    private function startNextQueuedOutbound(): void
    {
        if ($this->outboundSending || $this->queuedOutbound === []) {
            return;
        }

        $next = array_shift($this->queuedOutbound);
        if (! is_array($next)) {
            return;
        }

        $this->pendingReplyText = (string) ($next['text'] ?? '');
        $this->pendingReplyImages = [];
        $this->pendingReplyToMessageId = isset($next['reply_to_message_id']) ? (int) $next['reply_to_message_id'] : null;
        $this->pendingOutboundConversationId = (int) ($next['conversation_id'] ?? 0);
        $this->outboundSending = true;
        $this->dispatchPendingOutboundFlush();
    }

    protected function reconcilePendingOutboundWithMessages(ChannelConversation $conversation): void
    {
        if (
            ! $this->outboundSending
            || (int) $this->pendingOutboundConversationId !== (int) $conversation->id
            || $this->pendingReplyImages !== []
        ) {
            return;
        }

        $pendingTrimmed = trim($this->pendingReplyText);
        if ($pendingTrimmed === '') {
            return;
        }

        $cutoff = now()->subSeconds(90);
        foreach ($conversation->messages as $msg) {
            if ($msg->direction !== ChannelMessage::DIRECTION_OUTBOUND) {
                continue;
            }
            if ($msg->sent_at && $msg->sent_at->lt($cutoff)) {
                continue;
            }
            if (trim((string) ($msg->body ?? '')) === $pendingTrimmed) {
                $this->clearPendingOutbound();
                $this->startNextQueuedOutbound();

                return;
            }
        }
    }

    private function dispatchPendingOutboundFlush(): void
    {
        $this->keepComposerFocused();

        if (app()->runningUnitTests()) {
            $this->flushPendingOutbound(app(ChannelReplyService::class));

            return;
        }

        $this->js(<<<'JS'
            queueMicrotask(() => {
                const ta = document.querySelector('[data-inbox-reply-text]');
                if (ta && ! ta.disabled) {
                    ta.focus({ preventScroll: true });
                }
                $wire.flushPendingOutbound();
            });
        JS);
    }

    private function failPendingOutbound(string $error): void
    {
        $this->failedReplyText = $this->pendingReplyText;
        $this->failedReplyImages = array_values($this->pendingReplyImages);
        $this->failedReplyToMessageId = $this->pendingReplyToMessageId;
        $this->failedOutboundConversationId = $this->pendingOutboundConversationId;
        $this->failedOutboundError = $error;
        $this->outboundFailed = true;
        $this->clearPendingOutbound();
        $this->error = null;
        $this->statusMessage = null;
    }

    public function retryFailedOutbound(): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->outboundFailed || $this->failedOutboundConversationId === null) {
            return;
        }

        if ($this->outboundSending) {
            $this->error = 'Still sending a reply in another conversation.';

            return;
        }

        $this->pendingReplyText = $this->failedReplyText;
        $this->pendingReplyImages = array_values($this->failedReplyImages);
        $this->pendingReplyToMessageId = $this->failedReplyToMessageId;
        $this->pendingOutboundConversationId = $this->failedOutboundConversationId;
        $this->outboundSending = true;
        $this->clearFailedOutbound();
        $this->dispatchPendingOutboundFlush();
    }

    public function dismissFailedOutbound(): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->isFailedInOpenThread()) {
            return;
        }

        $this->clearFailedOutbound();
    }

    private function keepComposerFocused(): void
    {
        $this->js(<<<'JS'
            queueMicrotask(() => {
                const ta = document.querySelector('[data-inbox-reply-text]');
                if (ta && ! ta.disabled) {
                    ta.focus({ preventScroll: true });
                }
            });
        JS);
    }

    private function clearPendingOutbound(): void
    {
        $this->pendingReplyText = '';
        $this->pendingReplyImages = [];
        $this->pendingReplyToMessageId = null;
        $this->pendingOutboundConversationId = null;
        $this->outboundSending = false;
    }

    private function clearFailedOutbound(): void
    {
        $this->failedReplyText = '';
        $this->failedReplyImages = [];
        $this->failedReplyToMessageId = null;
        $this->failedOutboundConversationId = null;
        $this->failedOutboundError = null;
        $this->outboundFailed = false;
    }

    public function isSendingInOpenThread(): bool
    {
        return $this->outboundSending
            && $this->pendingOutboundConversationId !== null
            && (int) $this->pendingOutboundConversationId === (int) $this->selectedConversationId;
    }

    public function isFailedInOpenThread(): bool
    {
        return $this->outboundFailed
            && $this->failedOutboundConversationId !== null
            && (int) $this->failedOutboundConversationId === (int) $this->selectedConversationId;
    }

    private function resetComposer(): void
    {
        $this->replyText = '';
        $this->replyToMessageId = null;
        $this->suppressComposerImageEditAutoOpen = true;
        $this->replyImages = [];
        $this->suppressComposerImageEditAutoOpen = false;
        $this->closeComposerImageEdit();
    }

    public function isEditableComposerImage(mixed $file): bool
    {
        if (! ($file instanceof TemporaryUploadedFile || $file instanceof UploadedFile)) {
            return false;
        }

        $mime = strtolower((string) $file->getMimeType());

        return str_starts_with($mime, 'image/') && ! str_contains($mime, 'gif');
    }

    public function composerImagePreviewUrl(mixed $image): ?string
    {
        if (! is_object($image) || ! method_exists($image, 'temporaryUrl')) {
            return null;
        }

        try {
            return $image->temporaryUrl();
        } catch (Throwable) {
            return null;
        }
    }
}
