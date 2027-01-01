<?php

namespace App\Livewire\Admin\Concerns;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Channels\ChannelMessageImageMatchService;
use App\Services\Channels\ChannelReplyService;
use App\Support\AdminAccess;

trait ManagesInboxImageTools
{
    public function openComposerImageEdit(int $index): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->isEditableComposerImage($this->replyImages[$index] ?? null)) {
            return;
        }

        $this->error = null;
        $this->statusMessage = null;
        $this->imageEditMessageId = null;
        $this->editedReplyImage = null;
        $this->composerImageEditIndex = $index;
    }

    public function closeComposerImageEdit(): void
    {
        $this->composerImageEditIndex = null;
        $this->editedReplyImage = null;
    }

    public function applyEditedComposerImage(): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        $index = $this->composerImageEditIndex;
        if ($index === null || ! array_key_exists($index, $this->replyImages)) {
            $this->closeComposerImageEdit();

            return;
        }

        $this->validate([
            'editedReplyImage' => ['required', 'image', 'max:5120'],
        ]);

        $images = $this->replyImages;
        $images[$index] = $this->editedReplyImage;
        $this->suppressComposerImageEditAutoOpen = true;
        $this->replyImages = array_values($images);
        $this->suppressComposerImageEditAutoOpen = false;
        $this->closeComposerImageEdit();
    }

    public function reportReplyImageUploadError(?string $message = null): void
    {
        $this->error = $message
            ?: 'Image upload failed. Use JPG, PNG, WEBP, or GIF (max 5MB each).';
        $this->statusMessage = null;
    }

    public function openImageEdit(int $messageId): void
    {
        AdminAccess::ensureStaffAdmin();
        $this->error = null;
        $this->statusMessage = null;

        $message = $this->threadImageMessage($messageId);
        if (! $message) {
            $this->error = 'Image message not found.';

            return;
        }

        $this->ensureConversationSelected((int) $message->channel_conversation_id);
        $this->closePricedImageSend();
        $this->closeComposerImageEdit();
        $this->editedReplyImage = null;
        $this->imageEditMessageId = $message->id;
    }

    public function closeImageEdit(): void
    {
        $this->imageEditMessageId = null;
        $this->closeComposerImageEdit();
    }

    public function sendEditedImageReply(ChannelReplyService $replies): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        if (! $this->imageEditMessageId) {
            return;
        }

        $sourceMessage = $this->threadImageMessage($this->imageEditMessageId);
        if (! $sourceMessage) {
            $this->error = 'Image message not found.';
            $this->closeImageEdit();

            return;
        }

        $this->ensureConversationSelected((int) $sourceMessage->channel_conversation_id);

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);
        if (! $conversation) {
            $this->error = 'Conversation not found.';

            return;
        }

        $this->validate([
            'editedReplyImage' => ['required', 'image', 'max:5120'],
        ]);

        $replyTo = $sourceMessage->direction === ChannelMessage::DIRECTION_INBOUND
            ? $sourceMessage
            : null;

        $result = $replies->sendImage(
            $conversation,
            $this->editedReplyImage,
            '',
            false,
            $replyTo,
        );

        if (! $result['ok']) {
            $this->error = $result['error'] ?? 'Failed to send edited image.';

            return;
        }

        $this->markConversationRead($conversation, $replies);
        $this->closeImageEdit();
        $this->statusMessage = 'Edited image sent.';
    }

    private function resetImageTools(): void
    {
        $this->closeImageEdit();
        $this->closePricedImageSend();
        $this->inboundImageMatchState = [];
    }

    /**
     * Show persisted photo matches for the open thread; unmatched photos become "pending"
     * and are matched by the browser queue (inline in tests).
     */
    private function queueInboundImageMatching(): void
    {
        // Tests resolve inline so they can assert chips without a browser. A test that
        // needs the pending spinner (one request URL per photo) turns this off.
        $resolveInline = app()->runningUnitTests()
            && config('channels.image_match.resolve_inline_in_tests', true);

        $this->syncInboundImageMatchState(resolvePending: $resolveInline);
    }

    private function syncInboundImageMatchState(bool $resolvePending = false): void
    {
        if (! $this->selectedConversationId) {
            $this->inboundImageMatchState = [];

            return;
        }

        $matches = app(ChannelMessageImageMatchService::class);

        $messages = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->where('direction', ChannelMessage::DIRECTION_INBOUND)
            ->whereNotNull('media_url')
            ->latest('id')
            ->limit(self::IMAGE_MATCH_THREAD_LIMIT)
            ->get(['id', 'channel_conversation_id', 'direction', 'matched_product_id', 'media_mime', 'media_url', 'media_path', 'raw_payload', 'image_match_checked_at', 'image_match_meta'])
            ->reverse()
            ->filter(fn (ChannelMessage $message): bool => $message->isImageAttachment())
            ->values();

        $health = $messages->isNotEmpty() ? $matches->indexHealth() : null;
        $this->imageMatchNotices = $this->imageMatchNoticesFor($health);

        $stamp = null;
        if ($messages->contains(fn (ChannelMessage $message): bool => $message->image_match_checked_at !== null && ! $message->matched_product_id)) {
            try {
                $stamp = $matches->indexStamp();
            } catch (Throwable $e) {
                Log::warning('Inbox image match index stamp failed.', ['error' => $e->getMessage()]);
            }
        }

        // While catalog photos are still being signed the stamp changes constantly; re-checking
        // stored results then would only churn. They are re-checked once the index is complete.
        $refreshStale = $health !== null && $health['missing'] === 0;
        $stallSeconds = max(15, (int) config('channels.image_match.stall_seconds', 120));

        $pending = [];
        $stale = [];
        $stalled = [];
        $trackedPending = [];
        foreach ($messages as $index => $message) {
            $renderState = $matches->renderState($message, $stamp, $stallSeconds);

            if ($renderState === ChannelMessageImageMatchService::STATE_DONE
                || ($renderState === ChannelMessageImageMatchService::STATE_STALE && ! $refreshStale)) {
                continue;
            }

            if ($resolvePending && $renderState !== ChannelMessageImageMatchService::STATE_STALLED) {
                $messages[$index] = $matches->resolve($message);

                continue;
            }

            if ($renderState === ChannelMessageImageMatchService::STATE_STALLED) {
                $stalled[(int) $message->id] = 'stalled';
            } elseif ($renderState === ChannelMessageImageMatchService::STATE_STALE) {
                $stale[(int) $message->id] = true;
            } else {
                $trackedPending[$message->id.':'.$matches->attemptKey($message)] = true;
                if ($this->imageMatchNeverStarted($message, $matches->attemptKey($message), $stallSeconds)) {
                    $stalled[(int) $message->id] = 'not_started';
                } else {
                    $pending[(int) $message->id] = true;
                }
            }
        }
        $this->imageMatchPendingSince = array_intersect_key($this->imageMatchPendingSince, $trackedPending);

        $productNames = Product::query()
            ->whereIn('id', $messages->pluck('matched_product_id')->filter()->unique())
            ->pluck('name', 'id');

        $suggestions = $matches->suggestionRows(
            $messages->filter(fn (ChannelMessage $message): bool => ! $message->matched_product_id && ! isset($pending[(int) $message->id]) && ! isset($stalled[(int) $message->id])),
            self::IMAGE_MATCH_SUGGESTIONS,
        );

        $state = [];
        foreach ($messages as $message) {
            $key = (string) $message->id;

            if (isset($pending[(int) $message->id])) {
                $state[$key] = [
                    'status' => 'pending',
                    'match_url' => route('admin.inbox.image-match', ['message' => $message, 'attempt' => $matches->attemptKey($message)]),
                ];

                continue;
            }

            if (isset($stalled[(int) $message->id])) {
                $state[$key] = [
                    'status' => 'done',
                    'match_status' => ChannelMessageImageMatchService::STATUS_FAILED,
                    'error' => ChannelMessageImageMatchService::failureMessage($stalled[(int) $message->id]),
                ];

                continue;
            }

            $row = [
                'status' => 'done',
                'match_status' => is_array($message->image_match_meta) ? ($message->image_match_meta['status'] ?? null) : null,
            ];

            if (isset($stale[(int) $message->id])) {
                $row['refresh_url'] = route('admin.inbox.image-match', ['message' => $message, 'stamp' => substr(sha1((string) $stamp), 0, 10)]);
            }

            if (! $message->matched_product_id && ($failure = $matches->failure($message)) !== null) {
                $row['error'] = $failure['message'];
            }

            if ($message->matched_product_id) {
                $row['product_id'] = (int) $message->matched_product_id;
                $row['name'] = (string) ($productNames[(int) $message->matched_product_id] ?? 'Product');
                $row['match_percent'] = $matches->matchPercent($message);
                $row['strategy'] = $matches->strategy($message);
            }

            $rows = $suggestions[(int) $message->id] ?? [];
            if ($rows !== []) {
                $row['suggestions'] = array_map(fn (array $suggestion): array => [
                    'product_id' => $suggestion['product_id'],
                    'name' => $suggestion['name'],
                    'image_url' => $suggestion['image_url'],
                    'match_percent' => $suggestion['match_percent'],
                ], $rows);
            }

            $state[$key] = $row;
        }

        $this->inboundImageMatchState = $state;
    }

    /**
     * True when this inbox page has shown the photo as "pending" for longer than the stall
     * window without its match request ever starting (e.g. the inbox script failed to load).
     * Tracked per page, so another tab or a reload gets its own chance to match.
     */
    private function imageMatchNeverStarted(ChannelMessage $message, string $attemptKey, int $stallSeconds): bool
    {
        if (isset($message->image_match_meta['attempt_started_at'])) {
            return false;
        }

        $key = $message->id.':'.$attemptKey;
        $this->imageMatchPendingSince[$key] ??= now()->getTimestamp();

        return now()->getTimestamp() - $this->imageMatchPendingSince[$key] >= $stallSeconds;
    }

    /**
     * @param  array{total: int, signed: int, unreadable: int, missing: int, cache_writable: bool, index_write_failed: bool}|null  $health
     * @return list<array{message: string, action_url?: string, action_label?: string}>
     */
    private function imageMatchNoticesFor(?array $health): array
    {
        if ($health === null) {
            return [];
        }

        $notices = [];

        if ($health['missing'] > 0) {
            $notices[] = [
                'message' => sprintf(
                    'Photo matching index is incomplete: %s of %s catalog photos indexed, so matching is slower and can miss products.',
                    number_format($health['signed']),
                    number_format($health['total']),
                ),
                'action_url' => route('admin.image-hashes'),
                'action_label' => 'Build photo index',
            ];
        }

        if (! $health['cache_writable'] || $health['index_write_failed']) {
            $notices[] = [
                'message' => 'The server can’t write to storage/framework/cache, so the photo index is rebuilt on every match (slow). Make that folder writable (755 or 775) in your hosting file manager.',
            ];
        }

        return $notices;
    }

    private function clearMappingImageMatchState(): void
    {
        $this->mappingCroppedImage = null;
        $this->mappingImageMatches = [];
        $this->mappingImageMatchError = null;
        $this->mappingCropRegion = null;
    }

    /**
     * Tag modal: list the photo's stored candidates (matching first only if it never ran).
     */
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
        // Always list matches so staff can confirm before adding; do not auto-apply/close.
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

    private function threadImageMessage(int $messageId): ?ChannelMessage
    {
        if ($messageId <= 0) {
            return null;
        }

        $message = ChannelMessage::query()->whereKey($messageId)->first();

        if (! $message || ! $message->isImageAttachment()) {
            return null;
        }

        // When a conversation is explicitly selected, keep tools scoped to it.
        if ($this->selectedConversationId
            && (int) $message->channel_conversation_id !== (int) $this->selectedConversationId) {
            return null;
        }

        return $message;
    }

    private function inboundImageMessage(int $messageId): ?ChannelMessage
    {
        if ($messageId <= 0) {
            return null;
        }

        $message = ChannelMessage::query()->whereKey($messageId)->first();

        if (! $message
            || $message->direction !== ChannelMessage::DIRECTION_INBOUND
            || ! $message->isImageAttachment()) {
            return null;
        }

        // When a conversation is explicitly selected, keep tools scoped to it.
        if ($this->selectedConversationId
            && (int) $message->channel_conversation_id !== (int) $this->selectedConversationId) {
            return null;
        }

        return $message;
    }
}
