<?php

namespace App\Livewire\Admin;

use App\Jobs\SendInboxProductPickerReplyJob;
use App\Livewire\Admin\Concerns\ManagesInboxComposer;
use App\Livewire\Admin\Concerns\ManagesInboxImageTools;
use App\Livewire\Admin\Concerns\ManagesInboxOrderMapping;
use App\Livewire\Admin\Concerns\ManagesInboxProductPicker;
use App\Livewire\Admin\Concerns\ManagesInboxSync;
use App\Models\Category;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Admin\InboxRecentOrders;
use App\Services\Admin\InboxSnapshotBuilder;
use App\Services\Channels\ChannelInboxDiagnostics;
use App\Services\Channels\ChannelInboxPurgeService;
use App\Services\Channels\ChannelMessageImageMatchService;
use App\Services\Channels\ChannelMessageOrderMapper;
use App\Services\Channels\ChannelOrderDraftCatcher;
use App\Services\Channels\ChannelReplyService;
use App\Services\Channels\InboxAdvanceAutomationService;
use App\Services\Channels\InboxAutoReplyMistakeLog;
use App\Services\Channels\InboxColorGuaranteeAutomationService;
use App\Services\Channels\InboxDeliveryChargeAutomationService;
use App\Services\Channels\InboxHiReplyAutomationService;
use App\Services\Channels\InboxLocationAutomationService;
use App\Services\Channels\InboxOrderProcessAutomationService;
use App\Services\Channels\InboxPriceNegotiateAutomationService;
use App\Services\Channels\InboxPriceQueryAutomationService;
use App\Services\Channels\InboxQuickReplyMatcher;
use App\Services\Channels\InboxQuickReplyService;
use App\Services\Channels\InboxVoiceTranscriptService;
use App\Support\AdminAccess;
use App\Support\CategoryKnowledgeQuestions;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Title('Admin Inbox')]
#[Layout('components.layouts.admin')]
class AdminInbox extends Component
{
    use ManagesInboxComposer;
    use ManagesInboxImageTools;
    use ManagesInboxOrderMapping;
    use ManagesInboxProductPicker;
    use ManagesInboxSync;
    use WithFileUploads;

    /** Newest inbound photos per thread whose matches are tracked. */
    private const IMAGE_MATCH_THREAD_LIMIT = 60;

    private const IMAGE_MATCH_SUGGESTIONS = 3;

    /** @var array{left: float, top: float, width: float, height: float} */
    private const FULL_FRAME_REGION = ['left' => 0.0, 'top' => 0.0, 'width' => 1.0, 'height' => 1.0];

    #[Url]
    public string $channel = '';

    #[Url]
    public string $unread = '';

    #[Url]
    public string $window = '';

    #[Url]
    public string $linked = '';

    #[Url(as: 'conversation', history: false)]
    public ?int $selectedConversationId = null;

    /** Sticky desktop preview so poll reorder does not swap the open thread. */
    public ?int $desktopPreviewConversationId = null;

    public ?string $error = null;

    public ?string $statusMessage = null;

    /**
     * On small screens the inbox is a single pane: list or thread.
     * Desktop (xl+) always shows both columns.
     */
    public bool $mobileThreadOpen = false;

    /**
     * Filter selects stay collapsed behind a toggle until opened.
     */
    public bool $mobileFiltersOpen = false;

    /**
     * ISO-8601 timestamp of the last successful Graph sync (manual or poll).
     */
    public ?string $lastSyncedAt = null;

    /**
     * Highest channel_messages.id rendered by this Livewire instance.
     * Used by pollDbUpdates() to detect webhook-delivered messages without Graph calls.
     */
    public int $lastSeenMessageId = 0;

    /**
     * Last Graph sync failure message (kept until the next success).
     */
    public ?string $lastSyncError = null;

    /**
     * Transient toast for sync failures (poll or manual). Cleared on dismiss/success.
     */
    public ?string $syncToast = null;

    /** Compact draft strip under the thread header. */
    public bool $orderPanelOpen = false;

    /** Message currently targeted by the “Add to order fields” menu. */
    public ?int $mappingMessageId = null;

    /** Inbound message whose quick-reply tag picker is open. */
    public ?int $taggingQuickReplyMessageId = null;

    /** Browser text selection captured when opening the map menu (optional). */
    public ?string $mappingSelectedText = null;

    /** Active mapping field: phone|name|address|product|null */
    public ?string $mappingField = null;

    /**
     * Product modal intent: tag a catalog product on an inbound image, or add to the order draft.
     *
     * @var 'tag'|'order'
     */
    public string $mappingMode = 'order';

    /** Product search when mapping a message to Products. */
    public string $mappingProductSearch = '';

    public string $mappingProductCategory = '';

    public string $mappingProductStock = '';

    public string $mappingProductPriceMin = '';

    public string $mappingProductPriceMax = '';

    /**
     * @var list<array{id: int, name: string, price: float, sku?: ?string, stock_quantity?: int, image_url?: ?string}>
     */
    public array $mappingProductSuggestions = [];

    /** Cropped JPEG uploaded from the inbox product-match cropper. */
    public $mappingCroppedImage = null;

    /**
     * @var list<array{product_id: int, name: string, sku: ?string, price: float, stock_quantity: int, image_url: ?string, match_percent: float}>
     */
    public array $mappingImageMatches = [];

    public ?string $mappingImageMatchError = null;

    /**
     * Staff crop on the chat image (fractions of the original), learned on tag.
     *
     * @var array{left: float, top: float, width: float, height: float}|null
     */
    public ?array $mappingCropRegion = null;

    /** Inbound image message currently open in the edit-and-send modal. */
    public ?int $imageEditMessageId = null;

    /** Composer attachment currently open in the edit-before-send modal. */
    public ?int $composerImageEditIndex = null;

    /** Skip auto-opening the composer editor after applying an edit. */
    public bool $suppressComposerImageEditAutoOpen = false;

    /** Edited JPEG uploaded from the inbox image editor before send. */
    public $editedReplyImage = null;

    /** Inbound image message targeted by the priced-product send modal. */
    public ?int $pricedSendMessageId = null;

    /** Composer "+P" product picker (search + send images/link/price/priced image). */
    public bool $composerProductPickerOpen = false;

    /** Recent-order invoice open in the conversation-header preview modal. */
    public ?int $customerInvoicePreviewOrderId = null;

    /** Public relative path of the generated invoice JPEG. */
    public ?string $customerInvoicePreviewPath = null;

    public string $pricedSendSearch = '';

    public string $pricedSendCategory = '';

    public string $pricedSendPriceMin = '';

    public string $pricedSendPriceMax = '';

    /**
     * @var list<array{id: int, name: string, price: float, sku: ?string, category: ?string, image_url: ?string, priced_image_url: ?string, has_priced_image: bool}>
     */
    public array $pricedSendResults = [];

    public bool $pricedSendHasMore = false;

    /**
     * Product matches for inbound customer photos in the open thread, read from the
     * persisted per-photo result. "pending" photos are matched by the browser queue
     * (parallel POSTs to admin.inbox.image-match), never inside a Livewire request.
     *
     * @var array<string, array{
     *     status: 'pending'|'done',
     *     match_status?: ?string,
     *     match_url?: string,
     *     product_id?: int,
     *     name?: string,
     *     match_percent?: float,
     *     strategy?: string,
     *     suggestions?: list<array{product_id: int, name: string, image_url: ?string, match_percent: float}>
     * }>
     */
    public array $inboundImageMatchState = [];

    /**
     * Admin-facing problems that make photo matching slow or fail (index incomplete,
     * cache folder not writable), shown above the thread.
     *
     * @var list<array{message: string, action_url?: string, action_label?: string}>
     */
    public array $imageMatchNotices = [];

    /**
     * When this page first showed each photo attempt ("{messageId}:{attemptKey}") as pending.
     *
     * @var array<string, int>
     */
    public array $imageMatchPendingSince = [];

    /** When false, the open thread only shows recent messages (see thread_lookback_hours). */
    public bool $threadHistoryExpanded = false;

    /** Search message bodies in the open thread (searches full history). */
    public string $threadMessageSearch = '';

    /** Skip updatedSelectedConversationId when selectConversation already activated the thread. */
    private bool $suppressConversationUpdatedHook = false;

    public function mount(ChannelInboxPurgeService $purge, ChannelReplyService $replies, mixed $thread = null): void
    {
        AdminAccess::ensureStaffAdmin();

        $purge->purgeOnInboxLoad();

        $threadId = is_numeric($thread) ? (int) $thread : null;
        if ($threadId && ! $this->selectedConversationId) {
            $this->selectedConversationId = $threadId;
        }

        if ($this->selectedConversationId
            && ! ChannelConversation::query()->whereKey($this->selectedConversationId)->exists()) {
            $this->selectedConversationId = null;
            $this->mobileThreadOpen = false;
        }

        if ($this->selectedConversationId) {
            $this->mobileThreadOpen = true;
            $conversation = ChannelConversation::query()->find($this->selectedConversationId);
            if ($conversation) {
                $this->desktopPreviewConversationId = $conversation->id;
                $this->activateConversation($conversation, $replies);
            }
        }
    }

    public int $navSeq = 0;

    public int $conversationListLimit = 40;

    public function loadMoreConversations(): void
    {
        $this->conversationListLimit = min($this->conversationListLimit + 40, 400);
    }

    private function isStaleNavSeq(): bool
    {
        if ($this->navSeq <= 0 || ! auth()->id()) {
            return false;
        }

        $key = 'inbox:nav-seq:'.auth()->id();
        $latest = (int) Cache::get($key, 0);
        if ($this->navSeq < $latest) {
            return true;
        }

        Cache::put($key, $this->navSeq, 30);

        return false;
    }

    public function selectConversation(int $conversationId, ChannelReplyService $replies): void
    {
        if ($this->isStaleNavSeq()) {
            $this->skipRender();

            return;
        }

        $conversation = ChannelConversation::query()->findOrFail($conversationId);

        $this->suppressConversationUpdatedHook = true;
        $this->selectedConversationId = $conversation->id;
        $this->desktopPreviewConversationId = $conversation->id;
        $this->suppressConversationUpdatedHook = false;

        $this->activateConversation($conversation, $replies);
    }

    /**
     * Keep the mobile thread pane in sync when the browser Back/Forward
     * restores or clears ?conversation= (URL is replaceState; list→thread
     * pushes one history entry from the conversation list click handler).
     * Also marks website read + Messenger seen when a conversation opens via URL history.
     */
    public function updatedSelectedConversationId(?int $conversationId): void
    {
        if ($this->suppressConversationUpdatedHook) {
            return;
        }

        if ($conversationId === null) {
            $this->mobileThreadOpen = false;
            $this->resetConversationUi();

            return;
        }

        $conversation = ChannelConversation::query()->find($conversationId);

        if (! $conversation) {
            $this->selectedConversationId = null;
            $this->mobileThreadOpen = false;

            return;
        }

        $this->desktopPreviewConversationId = $conversation->id;
        $this->activateConversation($conversation, app(ChannelReplyService::class));
    }

    private function activateConversation(ChannelConversation $conversation, ChannelReplyService $replies): void
    {
        $this->mobileThreadOpen = true;
        $this->resetConversationUi();
        $this->markConversationRead($conversation, $replies);
        $this->queueInboundImageMatching();
    }

    private bool $skipDesktopPreviewOnce = false;

    public function closeMobileThread(): void
    {
        if ($this->isStaleNavSeq()) {
            $this->skipRender();

            return;
        }

        // Always return to the conversation list. Do not use history.back() —
        // the stack may hold a previous page outside Inbox. Mobile swipe-back is
        // handled in inbox-thread-history.js so it closes the thread instead of
        // restoring a previous ?conversation= URL.
        $this->skipDesktopPreviewOnce = true;
        $this->clearConversationFromUrl();
    }

    public function clearConversationFromUrl(): void
    {
        $this->selectedConversationId = null;
        $this->mobileThreadOpen = false;
        $this->resetConversationUi();
    }

    public function toggleMobileFilters(): void
    {
        $this->mobileFiltersOpen = ! $this->mobileFiltersOpen;
    }

    public function insertQuickReply(int $index, InboxQuickReplyService $quickReplies): void
    {
        $replies = $quickReplies->all();
        $reply = $replies[$index] ?? null;
        if (! is_array($reply) || ! isset($reply['body'])) {
            return;
        }

        $body = trim(str_replace(["\r\n", "\r"], "\n", (string) $reply['body']));
        if ($body === '') {
            return;
        }

        $this->replyText = $body;
        $this->error = null;
    }

    public function insertQuickReplyById(string $quickReplyId, InboxQuickReplyService $quickReplies): void
    {
        $reply = $quickReplies->find($quickReplyId);
        if ($reply === null) {
            return;
        }

        $this->replyText = $reply['body'];
        $this->error = null;
    }

    public function flagAutoReplyMistake(int $messageId): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->selectedConversationId) {
            return;
        }

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);
        $outbound = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->whereKey($messageId)
            ->first();

        if (! $conversation || ! $outbound) {
            return;
        }

        $replyTo = $outbound->reply_to_message_id
            ? ChannelMessage::query()->find($outbound->reply_to_message_id)
            : ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->where('direction', ChannelMessage::DIRECTION_INBOUND)
                ->where('id', '<', $outbound->id)
                ->orderByDesc('id')
                ->first();

        InboxAutoReplyMistakeLog::record($conversation, $outbound, $replyTo, auth()->id());
        $this->statusMessage = 'Auto-reply flagged to Mistakes Log.';
    }

    public function transcribeVoiceMessage(int $messageId, InboxVoiceTranscriptService $transcriber): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->selectedConversationId) {
            return;
        }

        $message = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->whereKey($messageId)
            ->first();

        if (! $message) {
            return;
        }

        try {
            $transcriber->transcribe($message);
            $this->error = null;
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function openQuickReplyTagMenu(int $messageId): void
    {
        AdminAccess::ensureStaffAdmin();
        if (! $this->selectedConversationId) {
            return;
        }

        $exists = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->where('direction', ChannelMessage::DIRECTION_INBOUND)
            ->whereKey($messageId)
            ->exists();

        if (! $exists) {
            return;
        }

        $this->taggingQuickReplyMessageId = $messageId;
        $this->mappingMessageId = null;
        $this->mappingField = null;
        $this->error = null;
    }

    public function closeQuickReplyTagMenu(): void
    {
        $this->taggingQuickReplyMessageId = null;
    }

    public function tagMessageQuickReply(int $messageId, string $quickReplyId, InboxQuickReplyMatcher $matcher, InboxQuickReplyService $quickReplies): void
    {
        AdminAccess::ensureStaffAdmin();
        if (! $this->selectedConversationId || $quickReplies->find($quickReplyId) === null) {
            return;
        }

        $message = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->where('direction', ChannelMessage::DIRECTION_INBOUND)
            ->whereKey($messageId)
            ->first();

        if ($message === null) {
            return;
        }

        $matcher->tag($message, $quickReplyId, auth()->id());
        $this->taggingQuickReplyMessageId = null;
        $this->error = null;

        $conversation = ChannelConversation::query()->find($this->selectedConversationId);
        if ($conversation) {
            $fresh = $message->fresh() ?? $message;
            InboxPriceQueryAutomationService::scheduleAfterInbound($conversation, $fresh);
            InboxHiReplyAutomationService::scheduleAfterInbound($conversation, $fresh);
            InboxColorGuaranteeAutomationService::scheduleAfterInbound($conversation, $fresh);
            InboxDeliveryChargeAutomationService::scheduleAfterInbound($conversation, $fresh);
            InboxLocationAutomationService::scheduleAfterInbound($conversation, $fresh);
            InboxAdvanceAutomationService::scheduleAfterInbound($conversation, $fresh);
            InboxPriceNegotiateAutomationService::scheduleAfterInbound($conversation, $fresh);
            InboxOrderProcessAutomationService::scheduleAfterInbound($conversation, $fresh);
        }
    }

    public function clearMessageQuickReply(int $messageId, InboxQuickReplyMatcher $matcher): void
    {
        AdminAccess::ensureStaffAdmin();
        if (! $this->selectedConversationId) {
            return;
        }

        $message = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->where('direction', ChannelMessage::DIRECTION_INBOUND)
            ->whereKey($messageId)
            ->first();

        if ($message === null) {
            return;
        }

        $matcher->clearTag($message);
        $this->taggingQuickReplyMessageId = null;
        $this->error = null;
    }

    public function loadOlderThreadHistory(): void
    {
        $this->threadHistoryExpanded = true;
    }

    public function clearThreadMessageSearch(): void
    {
        $this->threadMessageSearch = '';
    }

    public function setReplyTo(int $messageId): void
    {
        if (! $this->selectedConversationId) {
            return;
        }

        $target = ChannelMessage::query()
            ->where('channel_conversation_id', $this->selectedConversationId)
            ->whereKey($messageId)
            ->first();

        if (! $target) {
            return;
        }

        $this->replyToMessageId = $target->id;
        $this->error = null;
    }

    public function clearReplyTo(): void
    {
        $this->replyToMessageId = null;
    }

    public function clearReplyImages(): void
    {
        $this->suppressComposerImageEditAutoOpen = true;
        $this->replyImages = [];
        $this->suppressComposerImageEditAutoOpen = false;
        $this->closeComposerImageEdit();
    }

    public function removeReplyImage(int $index): void
    {
        if (! array_key_exists($index, $this->replyImages)) {
            return;
        }

        if ($this->composerImageEditIndex === $index) {
            $this->closeComposerImageEdit();
        } elseif ($this->composerImageEditIndex !== null && $this->composerImageEditIndex > $index) {
            $this->composerImageEditIndex--;
        }

        unset($this->replyImages[$index]);
        $this->suppressComposerImageEditAutoOpen = true;
        $this->replyImages = array_values($this->replyImages);
        $this->suppressComposerImageEditAutoOpen = false;
    }

    public function updatedReplyImages(): void
    {
        if ($this->suppressComposerImageEditAutoOpen) {
            return;
        }

        if ($this->replyImages === []) {
            $this->closeComposerImageEdit();

            return;
        }

        if ($this->composerImageEditIndex !== null
            && array_key_exists($this->composerImageEditIndex, $this->replyImages)) {
            return;
        }

        for ($index = count($this->replyImages) - 1; $index >= 0; $index--) {
            if ($this->isEditableComposerImage($this->replyImages[$index] ?? null)) {
                $this->openComposerImageEdit($index);

                return;
            }
        }
    }

    private function markConversationRead(ChannelConversation $conversation, ChannelReplyService $replies): void
    {
        // Website unread first so the list updates even if Graph mark_seen is slow/fails.
        // Graph mark_seen runs in a follow-up request so conversation open / send stay snappy.
        $conversation->markRead(auth()->id());
        $this->deferMessengerSeenForOpenThread();
    }

    private function resetConversationUi(): void
    {
        $this->resetComposer();
        $this->resetOrderMapping();
        $this->resetImageTools();
        $this->resetThreadHistory();
        $this->closeCustomerInvoicePreview();
        $this->error = null;
        $this->statusMessage = null;
    }

    private function matchedProductIdForMessage(int $messageId, ?ChannelMessage $message = null): int
    {
        $message ??= $this->inboundImageMessage($messageId);
        $state = $this->inboundImageMatchState[(string) $messageId]
            ?? $this->inboundImageMatchState[$messageId]
            ?? null;

        return (int) ($message?->matched_product_id
            ?? (is_array($state) ? ($state['product_id'] ?? 0) : 0));
    }

    /**
     * Desktop preview can show a thread without writing ?conversation= into the URL.
     * Image tools still need a selected conversation id for send/reply actions.
     */
    private function ensureConversationSelected(int $conversationId): void
    {
        if ($conversationId <= 0) {
            return;
        }

        if ($this->selectedConversationId === $conversationId) {
            return;
        }

        $this->selectedConversationId = $conversationId;
        $this->mobileThreadOpen = true;
    }

    private function resetPricedSendFilters(bool $refresh = false): void
    {
        $this->pricedSendSearch = '';
        $this->pricedSendCategory = '';
        $this->pricedSendPriceMin = '';
        $this->pricedSendPriceMax = '';
        $this->pricedSendHasMore = false;

        if ($refresh) {
            $this->refreshPricedSendResults();

            return;
        }

        $this->pricedSendResults = [];
    }

    /**
     * @return array{0: ChannelConversation, 1: Product, 2: ChannelMessage}|null
     */
    private function resolveTaggedProductContext(int $messageId, bool $withImages = false): ?array
    {
        AdminAccess::ensureStaffAdmin();

        $this->error = null;
        $this->statusMessage = null;

        $message = $this->inboundImageMessage($messageId);
        $productId = $this->matchedProductIdForMessage($messageId, $message);

        if (! $message || $productId <= 0) {
            $this->error = 'No product tagged on this image.';

            return null;
        }

        $product = $withImages
            ? Product::query()->with(['images' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])->find($productId)
            : Product::query()->whereKey($productId)->first();

        if (! $product) {
            $this->error = 'Tagged product not found.';

            return null;
        }

        $conversation = ChannelConversation::query()->find((int) $message->channel_conversation_id);
        if (! $conversation) {
            $this->error = 'Conversation not found.';

            return null;
        }

        $this->ensureConversationSelected((int) $conversation->id);

        return [$conversation, $product, $message];
    }

    /**
     * @return array{0: ChannelConversation, 1: Product, 2: ?ChannelMessage}|null
     */
    private function findMessageInThread(?ChannelConversation $conversation, ?int $messageId): ?ChannelMessage
    {
        if (! $conversation || ! $messageId) {
            return null;
        }

        return $conversation->messages->firstWhere('id', $messageId)
            ?? ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->whereKey($messageId)
                ->first();
    }

    private function resetThreadHistory(): void
    {
        $this->threadHistoryExpanded = false;
        $this->threadMessageSearch = '';
    }

    public function render(ChannelInboxDiagnostics $diagnostics)
    {
        $query = ChannelConversation::query()
            ->with([
                'draftOrder:id,order_number,status,name,phone,address,total',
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

        // Desktop convenience: sticky preview of one thread without writing ?conversation=.
        // Poll/sort must not swap the preview to whichever conversation is newest.
        $displayConversationId = $this->selectedConversationId;
        if ($displayConversationId === null && $conversations->isNotEmpty() && ! $this->mobileThreadOpen && ! $this->skipDesktopPreviewOnce) {
            $previewStillListed = $this->desktopPreviewConversationId !== null
                && $conversations->contains(
                    fn (ChannelConversation $conversation): bool => (int) $conversation->id === (int) $this->desktopPreviewConversationId
                );

            if ($previewStillListed) {
                $displayConversationId = (int) $this->desktopPreviewConversationId;
            } else {
                $displayConversationId = (int) $conversations->first()->id;
                $this->desktopPreviewConversationId = $displayConversationId;
            }
        }

        $threadSearch = trim($this->threadMessageSearch);
        $lookbackHours = max(1, (int) config('channels.inbox.thread_lookback_hours', 24));
        $threadSince = now()->subHours($lookbackHours);
        $hasOlderMessages = false;

        // If the selected id is outside the filtered list, still load it for the thread,
        // but never shrink the left list to that single conversation.
        // Do not Cache Eloquent graphs — file/redis serialization can return __PHP_Incomplete_Class.
        $selectedConversation = $displayConversationId
            ? ChannelConversation::query()
                ->with([
                    'draftOrder.items',
                    'user:id,phone',
                    'messages' => function ($q) use ($threadSearch, $threadSince) {
                        $q->with([
                            'replyTo:id,channel_conversation_id,direction,body,media_url,media_path,media_mime,raw_payload,sent_at',
                            'matchedProduct:id,category_id,name,sku,price,slug',
                            'matchedProduct.category:id,name,ai_reply_notes',
                            'matchedProduct.images' => fn ($images) => $images->orderByDesc('is_primary')->orderBy('sort_order')->limit(1),
                        ])->orderBy('sent_at')->orderBy('id');

                        if ($threadSearch !== '') {
                            $q->where('body', 'like', '%'.$threadSearch.'%');

                            return;
                        }

                        if (! $this->threadHistoryExpanded) {
                            $q->where(function ($window) use ($threadSince) {
                                $window->where('sent_at', '>=', $threadSince)
                                    ->orWhereNull('sent_at');
                            });
                        }
                    },
                ])
                ->find($displayConversationId)
            : null;

        if ($selectedConversation && $threadSearch === '' && ! $this->threadHistoryExpanded) {
            $hasOlderMessages = ChannelMessage::query()
                ->where('channel_conversation_id', $selectedConversation->id)
                ->whereNotNull('sent_at')
                ->where('sent_at', '<', $threadSince)
                ->exists();
        }

        $replyToMessage = $this->findMessageInThread($selectedConversation, $this->replyToMessageId);
        $quickReplies = app(InboxQuickReplyService::class)->all();
        $quickReplyMatcher = app(InboxQuickReplyMatcher::class);
        $quickReplyMatches = $selectedConversation
            ? $quickReplyMatcher->matchThread($selectedConversation, $quickReplies)
            : [];
        $pricedImageHints = [];
        $priceQueryMessageIds = [];
        $bulkPricedImageTargets = [];
        if ($selectedConversation) {
            foreach ($selectedConversation->messages as $threadMessage) {
                if ($quickReplyMatcher->shouldHighlightPricedImage(
                    $threadMessage,
                    $selectedConversation->messages,
                    $quickReplyMatches,
                )) {
                    $pricedImageHints[(int) $threadMessage->id] = true;
                }
                if (
                    $threadMessage->direction === ChannelMessage::DIRECTION_INBOUND
                    && $quickReplyMatcher->looksLikePriceQuery((string) ($threadMessage->body ?? ''))
                ) {
                    $priceQueryMessageIds[(int) $threadMessage->id] = true;
                }
            }
            if ($priceQueryMessageIds !== []) {
                $bulkPricedImageTargets = $quickReplyMatcher->bulkPricedImageTargets(
                    $selectedConversation,
                    app(ChannelMessageImageMatchService::class),
                );
            }
        }
        $mappingMessage = $this->findMessageInThread($selectedConversation, $this->mappingMessageId);
        $imageEditMessage = $this->findMessageInThread($selectedConversation, $this->imageEditMessageId);
        $pricedSendMessage = $this->findMessageInThread($selectedConversation, $this->pricedSendMessageId);

        $messengerSeenPendingHint = 'Graph mark_seen has not caught up yet. If Facebook Page Inbox stays unread, set this Meta app as Primary Receiver (or allow Conversation Routing takeover).';
        if ($selectedConversation?->needsMessengerSeenSync()) {
            $lastError = app(ChannelReplyService::class)->lastMarkSeenError($selectedConversation);
            if (is_string($lastError) && $lastError !== '') {
                $messengerSeenPendingHint = $lastError;
            }
        }

        $mappingProductCategories = $this->mappingField === ChannelMessageOrderMapper::FIELD_PRODUCT
            ? Category::query()->orderBy('name')->get(['id', 'name'])
            : collect();
        $pricedSendCategories = $this->isProductPickerOpen()
            ? Category::query()
                ->where('is_active', true)
                ->orderBy('display_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'thumb_image'])
            : collect();

        $categoryReplyNotes = [];
        if ($selectedConversation) {
            foreach ($selectedConversation->messages as $threadMessage) {
                $product = $threadMessage->matchedProduct;
                $cat = $product?->category;
                $primaryMaterial = $product?->materials?->first();
                $rawCatNotes = trim((string) ($cat?->ai_reply_notes ?? ''));
                $rawMatNotes = trim((string) ($primaryMaterial?->ai_reply_notes ?? ''));
                $groupKey = ($cat?->id ?? 0).':'.($primaryMaterial?->id ?? 0);
                if (($rawCatNotes === '' && $rawMatNotes === '') || isset($categoryReplyNotes[$groupKey])) {
                    continue;
                }
                $bullets = CategoryKnowledgeQuestions::mergedBulletsForInbox($rawCatNotes, $rawMatNotes);
                if ($bullets !== []) {
                    $label = collect([$cat?->name, $primaryMaterial?->name])->filter()->implode(' · ');
                    $categoryReplyNotes[$groupKey] = [
                        'category' => $label !== '' ? $label : 'Product Q&A',
                        'bullets' => array_slice($bullets, 0, 8),
                    ];
                }
            }
        }

        if ($selectedConversation) {
            $this->reconcilePendingOutboundWithMessages($selectedConversation);
        }

        $prevConversationId = null;
        $nextConversationId = null;
        if ($selectedConversation) {
            $conversationIds = $conversations->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
            $currentIndex = array_search((int) $selectedConversation->id, $conversationIds, true);
            if ($currentIndex !== false) {
                $prevConversationId = $currentIndex > 0 ? $conversationIds[$currentIndex - 1] : null;
                $nextConversationId = $currentIndex < count($conversationIds) - 1 ? $conversationIds[$currentIndex + 1] : null;
            } elseif ($conversationIds !== []) {
                $nextConversationId = $conversationIds[0];
            }
        }

        $this->lastSeenMessageId = (int) (ChannelMessage::query()->max('id') ?? 0);

        return view('livewire.admin.admin-inbox', [
            'conversations' => $conversations,
            'hasMoreConversations' => $hasMoreConversations,
            'selectedConversation' => $selectedConversation,
            'prevConversationId' => $prevConversationId,
            'nextConversationId' => $nextConversationId,
            'pendingPickerSendCount' => $selectedConversation
                ? SendInboxProductPickerReplyJob::pendingCount((int) $selectedConversation->id)
                : 0,
            'categoryReplyNotes' => array_values($categoryReplyNotes),
            'recentConversationOrders' => $selectedConversation
                ? app(InboxRecentOrders::class)->recent($selectedConversation)
                : collect(),
            'inboxDraftReady' => $selectedConversation
                ? app(ChannelOrderDraftCatcher::class)->readySummary($selectedConversation)
                : null,
            'inboxDraftBlocked' => $selectedConversation
                ? app(ChannelOrderDraftCatcher::class)->blockedSummary($selectedConversation)
                : null,
            'inboxOpenThread' => $selectedConversation
                ? app(InboxSnapshotBuilder::class)->thread($selectedConversation, $lookbackHours)
                : null,
            'replyToMessage' => $replyToMessage,
            'mappingMessage' => $mappingMessage,
            'imageEditMessage' => $imageEditMessage,
            'pricedSendMessage' => $pricedSendMessage,
            'mappingProductCategories' => $mappingProductCategories,
            'pricedSendCategories' => $pricedSendCategories,
            'composerProductPickerOpen' => $this->composerProductPickerOpen,
            'quickReplies' => $quickReplies,
            'quickReplyMatches' => $quickReplyMatches,
            'pricedImageHints' => $pricedImageHints,
            'priceQueryMessageIds' => $priceQueryMessageIds,
            'bulkPricedImageTargets' => $bulkPricedImageTargets,
            'hasOlderMessages' => $hasOlderMessages,
            'threadLookbackHours' => $lookbackHours,
            'realtimeEnabled' => $this->realtimeEnabled(),
            'graphPollSeconds' => $this->graphPollSeconds(),
            'dbPollSeconds' => $this->dbPollSeconds(),
            'openThreadPollSeconds' => $this->selectedConversationId
                && $selectedConversation
                && $selectedConversation->channel === ChannelConversation::CHANNEL_MESSENGER
                ? $this->openThreadPollSeconds()
                : 0,
            'messengerSeenPendingHint' => $messengerSeenPendingHint,
            'diagnostics' => $diagnostics->forInbox([
                'channel' => $this->channel,
                'unread' => $this->unread,
                'window' => $this->window,
                'linked' => $this->linked,
            ]),
        ]);
    }
}
