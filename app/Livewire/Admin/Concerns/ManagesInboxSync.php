<?php

namespace App\Livewire\Admin\Concerns;

use App\Livewire\Admin\Inbox\ConversationList;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Services\Channels\ChannelReplyService;
use App\Services\Channels\MessengerConversationSyncService;
use App\Services\Facebook\FacebookPageTokenService;
use App\Support\AdminAccess;

trait ManagesInboxSync
{
    public function syncFromFacebook(MessengerConversationSyncService $sync): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        $result = $sync->sync();
        $this->recordSyncResult($result, announceSuccess: true);

        if ($result['ok']) {
            $this->touchOpenThreadAfterSync($result);
        }
    }

    /**
     * Background Graph sync while the Inbox tab is open (wire:poll.visible).
     * Quiet on success so the UI is not spammed every poll.
     */
    public function pollSyncFromFacebook(MessengerConversationSyncService $sync): void
    {
        AdminAccess::ensureStaffAdmin();

        $beforeToast = $this->syncToast;
        $result = $sync->poll();
        $this->recordSyncResult($result, announceSuccess: false);

        if ($this->isStaleNavSeq()) {
            $this->skipRender();

            return;
        }

        // Local read-state only before render. Defer Graph mark_seen so a slow
        // Facebook call cannot delay Livewire morphing newly synced messages.
        $this->touchOpenThreadAfterSync($result);

        if (
            ($result['ok'] ?? false)
            && (int) ($result['messages'] ?? 0) === 0
            && (int) ($result['conversations'] ?? 0) === 0
            && $this->syncToast === $beforeToast
        ) {
            $this->skipRender();
        }
    }

    /**
     * Fast Graph catch-up for the open Messenger thread. List poll stays slow.
     * Skip render when nothing new so typing in the composer is not interrupted.
     */
    public function pollOpenThreadFromFacebook(MessengerConversationSyncService $sync): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->selectedConversationId) {
            $this->skipRender();

            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);

        if (
            ! $conversation
            || $conversation->channel !== ChannelConversation::CHANNEL_MESSENGER
            || trim((string) $conversation->external_user_id) === ''
        ) {
            $this->skipRender();

            return;
        }

        $result = $sync->pollUser((string) $conversation->external_user_id);

        if ($this->isStaleNavSeq() || ! $result['ok'] || (int) ($result['messages'] ?? 0) === 0) {
            $this->skipRender();

            return;
        }

        $this->touchOpenThreadAfterSync($result);
    }

    public function dismissSyncToast(): void
    {
        $this->syncToast = null;
    }

    public function dismissStatusMessage(): void
    {
        $this->statusMessage = null;
    }

    public function clearInboxError(): void
    {
        $this->error = null;
    }

    /**
     * Echo / Livewire listener: re-render list + open thread from DB (no Graph).
     * When the event targets the open conversation, also mark website read / defer seen.
     */
    public function refreshFromRealtime(?int $conversationId = null): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($conversationId && $this->selectedConversationId === $conversationId) {
            $this->touchOpenThreadAfterSync(['messages' => 1]);
        }
    }

    public function realtimeEnabled(): bool
    {
        return (bool) config('channels.inbox.realtime_enabled');
    }

    public function graphPollSeconds(): int
    {
        if ($this->realtimeEnabled()) {
            return max(10, (int) config('channels.inbox.graph_poll_seconds_realtime', 60));
        }

        return max(5, (int) config('channels.inbox.graph_poll_seconds', 45));
    }

    public function openThreadPollSeconds(): int
    {
        return max(3, min(15, (int) config('channels.inbox.graph_poll_open_thread_seconds', 5)));
    }

    public function dbPollSeconds(): int
    {
        if ($this->realtimeEnabled()) {
            return 0;
        }

        return max(1, min(10, (int) config('channels.inbox.db_poll_seconds', 2)));
    }

    /**
     * Fast DB-only check for webhook-delivered or staff-sent messages while
     * the browser tab is visible. Skips render when no new message exists so
     * typing in the composer is never interrupted.
     */
    public function pollDbUpdates(): void
    {
        AdminAccess::ensureStaffAdmin();

        $latestId = (int) (ChannelMessage::query()->max('id') ?? 0);

        if ($latestId <= $this->lastSeenMessageId) {
            $this->skipRender();

            return;
        }

        $previousId = $this->lastSeenMessageId;
        $this->lastSeenMessageId = $latestId;
        $this->dispatch('inbox-list-refresh')->to(ConversationList::class);

        if ($this->selectedConversationId) {
            $hasNewInOpenThread = ChannelMessage::query()
                ->where('channel_conversation_id', $this->selectedConversationId)
                ->where('id', '>', $previousId)
                ->exists();

            if ($hasNewInOpenThread) {
                $this->touchOpenThreadAfterSync(['messages' => 1]);
            }
        }
    }

    public function clearFilters(): void
    {
        $this->channel = '';
        $this->unread = '';
        $this->window = '';
        $this->linked = '';
    }

    /**
     * Retry Messenger mark_seen / thread takeover for the open thread.
     * Always invoke markSeen for Messenger threads so take_thread_control can
     * keep retrying even after a prior mark_seen "success" left Page Inbox unread.
     */
    public function retryMessengerSeen(ChannelReplyService $replies): void
    {
        if (! app()->runningUnitTests()) {
            $this->skipRender();
        }

        if (! $this->selectedConversationId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);

        if (! $conversation || $conversation->channel !== ChannelConversation::CHANNEL_MESSENGER) {
            return;
        }

        $replies->markSeen($conversation);
    }

    /**
     * Lightweight refresh for the open thread.
     * Retries Messenger mark_seen until Graph catches up to latest inbound.
     */
    public function refreshInbox(ChannelReplyService $replies): void
    {
        if (! $this->selectedConversationId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);

        if (! $conversation) {
            return;
        }

        if ($conversation->isUnread()) {
            $conversation->markRead(auth()->id());
        }

        $this->retryMessengerSeen($replies);
    }

    /**
     * After Graph sync, refresh the open thread without waiting on mark_seen.
     * Poll requests must stay fast so Livewire can morph new messages into the UI.
     *
     * @param  array{ok?: bool, messages?: int}  $result
     */
    private function touchOpenThreadAfterSync(array $result): void
    {
        if (! $this->selectedConversationId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);

        if (! $conversation) {
            return;
        }

        if ($conversation->isUnread()) {
            $conversation->markRead(auth()->id());
        }

        $this->queueMessengerSeen($conversation);

        // Photo matching is rebuilt when Graph actually ingested messages, or by
        // the dedicated 10s inbound-match poll / realtime hook.
        if ((int) ($result['messages'] ?? 0) > 0) {
            $this->queueInboundImageMatching();
        }
    }

    private function deferMessengerSeenForOpenThread(): void
    {
        if (! $this->selectedConversationId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);

        if (! $conversation) {
            return;
        }

        $this->queueMessengerSeen($conversation);
    }

    private function queueMessengerSeen(ChannelConversation $conversation): void
    {
        if ($conversation->channel !== ChannelConversation::CHANNEL_MESSENGER) {
            return;
        }

        // Prefer a follow-up Livewire request after morph (does not block new messages).
        // In HTTP tests / non-browser contexts, run mark_seen immediately.
        if (app()->runningUnitTests()) {
            $this->retryMessengerSeen(app(ChannelReplyService::class));

            return;
        }

        $conversationId = (int) $conversation->id;
        dispatch(function () use ($conversationId): void {
            $fresh = ChannelConversation::query()->find($conversationId);
            if ($fresh && $fresh->needsMessengerSeenSync()) {
                app(ChannelReplyService::class)->markSeen($fresh);
            }
        })->afterResponse();
    }

    /**
     * @param  array{ok: bool, message: string, conversations?: int, messages?: int, graph_threads?: int}  $result
     */
    private function recordSyncResult(array $result, bool $announceSuccess): void
    {
        if ($result['ok']) {
            $this->lastSyncedAt = now()->toIso8601String();
            $this->lastSyncError = null;
            $this->syncToast = null;

            if ($announceSuccess) {
                $this->statusMessage = $result['message'];
            }

            return;
        }

        $this->lastSyncError = $result['message'];
        $this->syncToast = $result['message'];

        if ($this->isFacebookTokenSyncError($result['message'])) {
            app(FacebookPageTokenService::class)->invalidateStatusCache();
            $this->dispatch('facebook-token-recheck');
        }

        if ($announceSuccess) {
            $this->error = $result['message'];
        }
    }

    private function isFacebookTokenSyncError(string $message): bool
    {
        $haystack = mb_strtolower($message);

        return str_contains($haystack, 'access token')
            || str_contains($haystack, 'oauth')
            || str_contains($haystack, 'session has expired')
            || str_contains($haystack, 'error validating')
            || str_contains($haystack, 'invalid oauth')
            || str_contains($haystack, 'page id is not configured');
    }
}
