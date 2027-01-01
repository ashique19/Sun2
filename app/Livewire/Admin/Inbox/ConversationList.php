<?php

namespace App\Livewire\Admin\Inbox;

use App\Models\ChannelConversation;
use App\Services\Channels\ChannelInboxDiagnostics;
use App\Support\AdminAccess;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;

class ConversationList extends Component
{
    #[Reactive]
    public string $channel = '';

    #[Reactive]
    public string $unread = '';

    #[Reactive]
    public string $window = '';

    #[Reactive]
    public string $linked = '';

    #[Reactive]
    public ?int $selectedConversationId = null;

    public int $conversationListLimit = 40;

    public int $refreshTick = 0;

    public function mount(
        string $channel = '',
        string $unread = '',
        string $window = '',
        string $linked = '',
        ?int $selectedConversationId = null,
        int $conversationListLimit = 40,
    ): void {
        AdminAccess::ensureStaffAdmin();

        $this->channel = $channel;
        $this->unread = $unread;
        $this->window = $window;
        $this->linked = $linked;
        $this->selectedConversationId = $selectedConversationId;
        $this->conversationListLimit = max(40, min($conversationListLimit, 400));
    }

    #[On('inbox-list-refresh')]
    public function refreshList(): void
    {
        $this->refreshTick++;
    }

    public function loadMoreConversations(): void
    {
        $this->conversationListLimit = min($this->conversationListLimit + 40, 400);
        $this->dispatch('inbox-list-limit-changed', limit: $this->conversationListLimit);
    }

    public function render(ChannelInboxDiagnostics $diagnostics)
    {
        $query = ChannelConversation::query()
            ->with([
                'draftOrder:id,order_number,status,total',
                'latestMessage' => fn ($q) => $q->select([
                    'channel_messages.id',
                    'channel_messages.channel_conversation_id',
                    'channel_messages.direction',
                    'channel_messages.body',
                    'channel_messages.media_url',
                    'channel_messages.media_path',
                    'channel_messages.media_mime',
                    'channel_messages.raw_payload',
                    'channel_messages.sent_at',
                ]),
            ])
            ->orderByRaw('COALESCE(last_inbound_at, last_outbound_at, created_at) desc');

        if ($this->channel !== '') {
            $query->where('channel', $this->channel);
        }

        if ($this->unread === '1') {
            $query->where(function ($q) {
                $q->whereNull('last_read_at')
                    ->orWhereColumn('last_inbound_at', '>', 'last_read_at');
            });
        }

        if ($this->window === '1') {
            $query->whereNotNull('last_inbound_at')
                ->where('last_inbound_at', '>', now()->subHours(24));
        }

        if ($this->linked === '1') {
            $query->whereNotNull('draft_order_id');
        }

        $listLimit = max(40, min($this->conversationListLimit, 400));
        $fetchedConversations = $query->limit($listLimit + 1)->get();
        $hasMoreConversations = $fetchedConversations->count() > $listLimit;
        $conversations = $hasMoreConversations
            ? $fetchedConversations->take($listLimit)->values()
            : $fetchedConversations;

        $diag = $diagnostics->forInbox([
            'channel' => $this->channel,
            'unread' => $this->unread,
            'window' => $this->window,
            'linked' => $this->linked,
        ]);

        return view('livewire.admin.inbox.conversation-list', [
            'conversations' => $conversations,
            'hasMoreConversations' => $hasMoreConversations,
            'diagnostics' => $diag,
        ]);
    }
}
