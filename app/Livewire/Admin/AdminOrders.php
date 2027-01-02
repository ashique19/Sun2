<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ManagesProductImagePreview;
use App\Models\Courier;
use App\Models\Order;
use App\Services\Admin\AdminOrderService;
use App\Services\Admin\CustomerOrderRiskService;
use App\Services\Admin\OpenNewOrderFinder;
use App\Services\Admin\OrderDeliveryReturnService;
use App\Services\Admin\OrderDispatchService;
use App\Services\Admin\OrderMergeService;
use App\Services\Admin\ProductShareListService;
use App\Services\Channels\ChannelOrderDraftService;
use App\Services\Channels\ChannelReplyService;
use App\Services\Couriers\CourierApiRegistry;
use App\Services\Couriers\CourierTrackingService;
use App\Support\AdminAccess;
use App\Support\AdminOrderSegment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.admin')]
class AdminOrders extends Component
{
    use ManagesProductImagePreview;
    use WithPagination;

    public string $segment = 'new';

    #[Url]
    public string $search = '';

    #[Url]
    public string $dateFrom = '';

    #[Url]
    public string $dateTo = '';

    /** @var list<int> */
    public array $selected = [];

    public bool $showSendToModal = false;

    public bool $showDispatchBreakdown = false;

    public string $dispatchDateFilter = '';

    public string $dispatchCategoryFilter = '';

    public string $sendToCourierSlug = '';

    public bool $showDispatchModal = false;

    public ?int $dispatchCourierId = null;

    public bool $showBulkSendProgress = false;

    public bool $bulkSending = false;

    /**
     * @var array<int, array{order_id:int,order_number:string,customer:string,status:string,message:?string,tracker:?string}>
     */
    public array $bulkSendRows = [];

    /**
     * Live / stored courier delivery status keyed by order id.
     *
     * @var array<int, string|null>
     */
    public array $courierLiveStatuses = [];

    public int $listRevision = 0;

    public bool $showPartialModal = false;

    public ?int $partialOrderId = null;

    public string $partialOrderNumber = '';

    /** @var array<int|string, int|string> */
    public array $partialReturns = [];

    public string $partialCollectedTk = '0';

    public string $partialExpectedCod = '0';

    public string $partialCourierCharge = '0';

    /** dispatched = rider partial; delivered = post-delivery H/R. */
    public string $partialMode = 'dispatched';

    /** @var list<array{id:int,name:string,quantity:int,image:?string}> */
    public array $partialItems = [];

    public bool $showConversationModal = false;

    public ?int $conversationOrderId = null;

    public string $conversationTitle = '';

    /** @var list<array{id:int,direction:string,body:?string,media_url:?string,sent_at:?string}> */
    public array $conversationMessages = [];

    public string $replyText = '';

    public ?string $conversationError = null;

    public bool $conversationWithinWindow = false;

    public function mount(string $segment = 'new'): void
    {
        $this->segment = AdminOrderSegment::isValid($segment) ? $segment : 'new';

        if (AdminAccess::isModeratorOnly() && $this->segment !== 'new') {
            $this->redirect(route('admin.orders.new'), navigate: true);

            return;
        }

        $courierRegistry = app(CourierApiRegistry::class);

        $apiCouriers = Courier::query()
            ->where('is_active', true)
            ->whereIn('slug', $courierRegistry->configuredSlugs())
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $this->sendToCourierSlug = (string) (
            $apiCouriers->firstWhere('is_default', true)?->slug
            ?? $apiCouriers->firstWhere('slug', 'steadfast')?->slug
            ?? $apiCouriers->first()?->slug
            ?? ''
        );

        $this->dispatchCourierId = Courier::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->value('id');

    }

    public function switchSegment(string $segment): void
    {
        if (AdminAccess::isModeratorOnly()) {
            return;
        }

        if (! AdminOrderSegment::isValid($segment) || $this->segment === $segment) {
            return;
        }

        $this->segment = $segment;
        $this->resetPage();
        $this->selected = [];
        $this->closeSendModals();
        $this->courierLiveStatuses = [];

        $this->js('history.replaceState({}, "", '.json_encode(route('admin.orders.'.$segment)).')');
    }

    public function updatedSearch(): void
    {
        $this->resetListFilters();
    }

    public function updatedDateFrom(): void
    {
        $this->dateFrom = $this->normalizedDate($this->dateFrom);
        $this->resetListFilters();
    }

    public function updatedDateTo(): void
    {
        $this->dateTo = $this->normalizedDate($this->dateTo);
        $this->resetListFilters();
    }

    public function clearDateRange(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetListFilters();
    }

    private function resetListFilters(): void
    {
        $this->resetPage();
        $this->selected = [];
        $this->courierLiveStatuses = [];
    }

    private function normalizedDate(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value, 'Asia/Dhaka')->toDateString();
        } catch (\Throwable) {
            return '';
        }
    }

    public function toggleOrder(int $orderId): void
    {
        if (AdminAccess::isModeratorOnly()) {
            return;
        }

        $orderId = (int) $orderId;

        if (in_array($orderId, $this->selected, true)) {
            $this->selected = array_values(array_diff($this->selected, [$orderId]));
        } else {
            $this->selected = [...$this->selected, $orderId];
        }
    }

    public function togglePageSelection(): void
    {
        if (AdminAccess::isModeratorOnly()) {
            return;
        }

        $pageIds = $this->pageOrderIds();

        if ($pageIds === []) {
            return;
        }

        $selectedOnPage = array_values(array_intersect($this->selected, $pageIds));
        $allSelected = count($selectedOnPage) === count($pageIds);

        if ($allSelected) {
            $this->selected = array_values(array_diff($this->selected, $pageIds));
        } else {
            $this->selected = array_values(array_unique(array_merge($this->selected, $pageIds)));
        }
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function listSelectedProducts(ProductShareListService $shares): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            return;
        }

        $share = $shares->createFromOrders($this->selected, auth()->id());
        $url = route('share.products', $share->token);

        $this->js('window.open('.json_encode($url).', "_blank")');
    }

    public function printSelected(): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            return;
        }

        $ids = collect($this->selected)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return;
        }

        $url = route('admin.orders.print-selected', ['ids' => implode(',', $ids)]);

        $this->js('window.open('.json_encode($url).', "_blank")');
    }

    public function deleteOrder(int $orderId, AdminOrderService $orders): void
    {
        AdminAccess::ensureStaffAdmin();

        $order = Order::query()->find($orderId);

        if (! $order) {
            return;
        }

        $orders->delete($order);
        $this->selected = array_values(array_diff($this->selected, [(int) $orderId]));
    }

    public function discardSelectedDrafts(AdminOrderService $orders): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'draft-ai' || $this->selected === []) {
            return;
        }

        $selectedIds = array_values(array_unique(array_map('intval', $this->selected)));
        $drafts = Order::query()
            ->whereIn('id', $selectedIds)
            ->get()
            ->filter(fn (Order $order): bool => $order->isAiDraft());

        $discarded = 0;
        foreach ($drafts as $draft) {
            $orders->delete($draft);
            $discarded++;
        }

        $this->selected = [];
        $this->listRevision++;

        if ($discarded > 0) {
            session()->flash('status', "Discarded {$discarded} AI draft order(s).");
        }
    }

    public function confirmDraft(int $orderId, ChannelOrderDraftService $drafts): void
    {
        AdminAccess::ensureStaffAdmin();

        $order = Order::query()->find($orderId);

        if (! $order || ! $order->isAiDraft()) {
            return;
        }

        $drafts->confirm($order, auth()->id());
        $this->listRevision++;
    }

    public function acknowledgeOpenNew(int $targetId): void
    {
        AdminAccess::ensureStaffAdmin();

        $target = Order::query()
            ->whereKey($targetId)
            ->where('status', Order::STATUS_NEW)
            ->first();

        if (! $target) {
            return;
        }

        $this->redirect(route('admin.orders.show', $target), navigate: true);
    }

    public function mergeIntoOpenNew(int $draftId, int $targetId, OrderMergeService $merge, OpenNewOrderFinder $finder): void
    {
        AdminAccess::ensureStaffAdmin();

        $draft = Order::query()->find($draftId);
        if (! $draft || ! $draft->isAiDraft()) {
            return;
        }

        $target = $finder->findMatchingNew($targetId, (string) $draft->phone, (int) $draft->id);
        if (! $target) {
            return;
        }

        $merged = $merge->mergeDraftIntoNew($draft, $target, auth()->id());
        $this->redirect(route('admin.orders.show', $merged), navigate: true);
    }

    public function clearCustomerNote(int $orderId): void
    {
        AdminAccess::ensureStaffAdmin();

        $order = Order::query()->find($orderId);

        if (! $order || blank($order->customer_note)) {
            return;
        }

        $order->forceFill(['customer_note' => null])->save();
        $this->listRevision++;
    }

    public function openConversation(int $orderId): void
    {
        AdminAccess::ensureStaffAdmin();

        $order = Order::query()
            ->with(['channelConversation.messages'])
            ->find($orderId);

        if (! $order || ! $order->channelConversation) {
            return;
        }

        $conversation = $order->channelConversation;
        $this->conversationOrderId = $order->id;
        $this->conversationTitle = ucfirst((string) $conversation->channel).' · '.($conversation->customer_name ?: $order->name);
        $this->conversationWithinWindow = $conversation->isWithinMessagingWindow();
        $this->conversationError = null;
        $this->replyText = '';
        $this->conversationMessages = $conversation->messages->map(fn ($message) => [
            'id' => (int) $message->id,
            'direction' => (string) $message->direction,
            'body' => $message->body,
            'media_url' => $message->media_url,
            'sent_at' => $message->sent_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A'),
        ])->all();
        $this->showConversationModal = true;
    }

    public function closeConversation(): void
    {
        $this->showConversationModal = false;
        $this->conversationOrderId = null;
        $this->conversationTitle = '';
        $this->conversationMessages = [];
        $this->replyText = '';
        $this->conversationError = null;
        $this->conversationWithinWindow = false;
    }

    public function sendConversationReply(ChannelReplyService $replies): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->conversationError = null;

        if (! $this->conversationOrderId) {
            return;
        }

        $order = Order::query()
            ->with('channelConversation')
            ->find($this->conversationOrderId);

        if (! $order?->channelConversation) {
            $this->conversationError = 'Conversation not found.';

            return;
        }

        $result = $replies->sendText($order->channelConversation, $this->replyText);

        if (! $result['ok']) {
            $this->conversationError = $result['error'] ?? 'Failed to send reply.';

            return;
        }

        $this->replyText = '';
        $this->openConversation((int) $order->id);
    }

    public function deleteSelected(AdminOrderService $orders): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->selected === []) {
            return;
        }

        $toDelete = Order::query()
            ->whereIn('id', $this->selected)
            ->get();

        foreach ($toDelete as $order) {
            $orders->delete($order);
        }

        $this->selected = [];
        $this->closeSendModals();
    }

    public function quickDispatch(int $orderId, OrderDispatchService $dispatch): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'new') {
            return;
        }

        $order = Order::query()->find($orderId);

        if (! $order || ! in_array($order->status, ['new', 'confirmed'], true)) {
            return;
        }

        $courierId = Courier::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->value('id');

        if (! $courierId) {
            return;
        }

        $dispatch->markAsDispatched($order, (int) $courierId);
        $this->selected = array_values(array_diff($this->selected, [(int) $orderId]));
    }

    public function markDelivered(int $orderId, OrderDeliveryReturnService $settlement): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'dispatched') {
            return;
        }

        $order = Order::query()->find($orderId);

        if (! $order || $order->status !== 'dispatched') {
            return;
        }

        $settlement->markDelivered($order);
        $this->removeSettledFromList([(int) $orderId]);
    }

    public function markSelectedDelivered(OrderDeliveryReturnService $settlement): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'dispatched' || $this->selected === []) {
            return;
        }

        $orders = Order::query()
            ->whereIn('id', $this->selected)
            ->where('status', 'dispatched')
            ->get();

        $settledIds = [];

        foreach ($orders as $order) {
            $settlement->markDelivered($order);
            $settledIds[] = (int) $order->id;
        }

        $this->removeSettledFromList($settledIds);
    }

    public function cancelAndReturn(int $orderId, OrderDeliveryReturnService $settlement): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'dispatched') {
            return;
        }

        $order = Order::query()->find($orderId);

        if (! $order || $order->status !== 'dispatched') {
            return;
        }

        $settlement->cancelAndReturn($order);
        $this->removeSettledFromList([(int) $orderId]);
    }

    public function markReturnReceived(int $orderId, OrderDeliveryReturnService $settlement): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'return-pending') {
            return;
        }

        $order = Order::query()->find($orderId);

        if (! $order || ! $order->has_return) {
            return;
        }

        $settlement->markReturnReceived($order);
        $this->removeSettledFromList([(int) $orderId]);
    }

    public function undoReturnReceived(int $orderId, OrderDeliveryReturnService $settlement): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'return-pending') {
            return;
        }

        $order = Order::query()->find($orderId);

        if (! $order) {
            return;
        }

        $settlement->undoReturnReceived($order);
    }

    public function toggleHasReturn(int $orderId, OrderDeliveryReturnService $settlement): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! in_array($this->segment, ['return-pending', 'delivered'], true)) {
            return;
        }

        $order = Order::query()->find($orderId);

        if (! $order) {
            return;
        }

        if ($this->segment === 'delivered') {
            if ($order->status !== 'delivered' || $order->has_return) {
                return;
            }

            $this->openDeliveredHasReturn($orderId);

            return;
        }

        $next = ! (bool) $order->has_return;
        $settlement->setHasReturn($order, $next);

        if (! $next) {
            $this->removeSettledFromList([(int) $orderId]);
        }
    }

    public function openPartialReturn(int $orderId): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'dispatched') {
            return;
        }

        $order = Order::query()
            ->with(['items:id,order_id,name,quantity,product_image,returned_quantity'])
            ->find($orderId);

        if (! $order || $order->status !== 'dispatched') {
            return;
        }

        $this->partialOrderId = (int) $order->id;
        $this->partialOrderNumber = (string) $order->order_number;
        $this->partialExpectedCod = (string) (int) round($order->collectableAmount());
        $this->partialCourierCharge = (string) (int) round((float) ($order->courier_charge ?? 0));
        // Prefill with expected COD — admin edits to what the rider actually collected.
        $this->partialCollectedTk = $this->partialExpectedCod;
        $this->partialReturns = [];
        $this->partialItems = [];

        foreach ($order->items as $item) {
            $this->partialItems[] = [
                'id' => (int) $item->id,
                'name' => (string) $item->name,
                'quantity' => (int) $item->quantity,
                'image' => $item->imageUrl(),
            ];
            $this->partialReturns[$item->id] = 0;
        }

        $this->partialMode = 'dispatched';
        $this->showPartialModal = true;
        $this->resetErrorBag();
    }

    public function openDeliveredHasReturn(int $orderId): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'delivered') {
            return;
        }

        $order = Order::query()
            ->with(['items:id,order_id,name,quantity,product_image,returned_quantity'])
            ->find($orderId);

        if (! $order || $order->status !== 'delivered' || $order->has_return) {
            return;
        }

        $this->partialOrderId = (int) $order->id;
        $this->partialOrderNumber = (string) $order->order_number;
        $this->partialExpectedCod = '0';
        $this->partialCourierCharge = '0';
        $this->partialCollectedTk = '0';
        $this->partialMode = 'delivered';
        $this->partialReturns = [];
        $this->partialItems = [];

        foreach ($order->items as $item) {
            $this->partialItems[] = [
                'id' => (int) $item->id,
                'name' => (string) $item->name,
                'quantity' => (int) $item->quantity,
                'image' => $item->imageUrl(),
            ];
            $this->partialReturns[$item->id] = (int) $item->returned_quantity;
        }

        $this->showPartialModal = true;
        $this->resetErrorBag();
    }

    public function closePartialModal(): void
    {
        $this->showPartialModal = false;
        $this->partialOrderId = null;
        $this->partialOrderNumber = '';
        $this->partialReturns = [];
        $this->partialItems = [];
        $this->partialCollectedTk = '0';
        $this->partialExpectedCod = '0';
        $this->partialCourierCharge = '0';
        $this->partialMode = 'dispatched';
        $this->resetErrorBag();
    }

    public function submitPartialReturn(OrderDeliveryReturnService $settlement): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->partialOrderId) {
            return;
        }

        if ($this->partialMode === 'delivered') {
            $this->submitDeliveredHasReturn($settlement);

            return;
        }

        if ($this->segment !== 'dispatched') {
            return;
        }

        $this->validate([
            'partialCollectedTk' => ['required', 'numeric', 'min:0'],
            'partialReturns' => ['required', 'array'],
            'partialReturns.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $order = Order::query()->find($this->partialOrderId);

        if (! $order || $order->status !== 'dispatched') {
            $this->closePartialModal();

            return;
        }

        $returned = [];
        foreach ($this->partialReturns as $itemId => $qty) {
            $returned[(int) $itemId] = (int) $qty;
        }

        $settlement->partialReturn(
            $order,
            $returned,
            (float) $this->partialCollectedTk,
        );

        $settledId = (int) $order->id;
        $this->closePartialModal();
        $this->removeSettledFromList([$settledId]);
    }

    private function submitDeliveredHasReturn(OrderDeliveryReturnService $settlement): void
    {
        if ($this->segment !== 'delivered') {
            return;
        }

        $this->validate([
            'partialReturns' => ['required', 'array'],
            'partialReturns.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $order = Order::query()->find($this->partialOrderId);

        if (! $order || $order->status !== 'delivered' || $order->has_return) {
            $this->closePartialModal();

            return;
        }

        $returned = [];
        foreach ($this->partialReturns as $itemId => $qty) {
            $returned[(int) $itemId] = (int) $qty;
        }

        $settlement->flagDeliveredReturn($order, $returned);

        $settledId = (int) $order->id;
        $this->closePartialModal();
        $this->removeSettledFromList([$settledId]);
    }

    /**
     * @param  list<int>  $orderIds
     */
    private function removeSettledFromList(array $orderIds): void
    {
        $orderIds = array_values(array_unique(array_map('intval', $orderIds)));

        if ($orderIds === []) {
            return;
        }

        $this->selected = array_values(array_diff($this->selected, $orderIds));

        foreach ($orderIds as $orderId) {
            unset($this->courierLiveStatuses[$orderId]);
        }

        $this->listRevision++;

        if ($this->getPage() > 1 && $this->filteredOrdersQuery()->forPage($this->getPage(), 20)->count() === 0) {
            $this->previousPage();
        }
    }

    public function openSendTo(): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! in_array($this->segment, ['new', 'dispatched'], true) || $this->selected === []) {
            return;
        }

        $this->showSendToModal = true;
        $this->showDispatchModal = false;
        $this->showBulkSendProgress = false;
        $this->bulkSendRows = [];
        $this->bulkSending = false;
    }

    public function openDispatch(): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'new' || $this->selected === []) {
            return;
        }

        $courierIds = Order::query()
            ->whereIn('id', $this->selected)
            ->whereNotNull('courier_id')
            ->distinct()
            ->pluck('courier_id');

        if ($courierIds->count() === 1) {
            $this->dispatchCourierId = (int) $courierIds->first();
        } elseif (! $this->dispatchCourierId) {
            $this->dispatchCourierId = Courier::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->value('id');
        }

        $this->showDispatchModal = true;
        $this->showSendToModal = false;
        $this->showBulkSendProgress = false;
        $this->resetErrorBag('dispatchCourierId');
    }

    public function closeSendModals(): void
    {
        $this->showSendToModal = false;
        $this->showDispatchModal = false;
        $this->showBulkSendProgress = false;
        $this->bulkSending = false;
        $this->bulkSendRows = [];
        $this->closePartialModal();
    }

    public function submitBulkDispatch(OrderDispatchService $dispatch): void
    {
        AdminAccess::ensureStaffAdmin();

        if ($this->segment !== 'new' || $this->selected === []) {
            return;
        }

        $this->validate([
            'dispatchCourierId' => ['required', 'integer', 'exists:couriers,id'],
        ]);

        $orders = Order::query()
            ->whereIn('id', $this->selected)
            ->orderBy('id')
            ->get();

        foreach ($orders as $order) {
            if (! in_array($order->status, ['new', 'confirmed'], true)) {
                continue;
            }

            $dispatch->markAsDispatched($order, (int) $this->dispatchCourierId);
        }

        $this->selected = [];
        $this->showDispatchModal = false;
    }

    public function startBulkSend(CourierApiRegistry $courierRegistry): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! in_array($this->segment, ['new', 'dispatched'], true) || $this->selected === []) {
            return;
        }

        $this->validate([
            'sendToCourierSlug' => ['required', 'string', 'max:64'],
        ]);

        if (! $courierRegistry->isConfigured($this->sendToCourierSlug)) {
            $this->addError('sendToCourierSlug', 'That courier API is not configured.');

            return;
        }

        $orders = Order::query()
            ->whereIn('id', $this->selected)
            ->whereIn('status', ['new', 'confirmed', 'dispatched'])
            ->orderBy('id')
            ->get(['id', 'order_number', 'name', 'status', 'courier_tracker']);

        if ($orders->isEmpty()) {
            return;
        }

        $this->bulkSendRows = [];

        foreach ($orders as $order) {
            $this->bulkSendRows[$order->id] = [
                'order_id' => (int) $order->id,
                'order_number' => (string) $order->order_number,
                'customer' => (string) $order->name,
                'status' => 'pending',
                'message' => null,
                'tracker' => null,
            ];
        }

        $this->showSendToModal = false;
        $this->showBulkSendProgress = true;
        $this->bulkSending = true;

        $this->js('setTimeout(() => $wire.dispatchNextSelected(), 50)');
    }

    public function dispatchNextSelected(OrderDispatchService $dispatch): void
    {
        AdminAccess::ensureStaffAdmin();

        if (! $this->bulkSending || $this->sendToCourierSlug === '') {
            return;
        }

        $nextId = null;

        foreach ($this->bulkSendRows as $orderId => $row) {
            if (($row['status'] ?? '') === 'pending') {
                $nextId = (int) $orderId;
                break;
            }
        }

        if ($nextId === null) {
            $this->bulkSending = false;

            return;
        }

        $this->bulkSendRows[$nextId]['status'] = 'sending';
        $this->bulkSendRows[$nextId]['message'] = null;

        try {
            $order = Order::query()->findOrFail($nextId);

            if (! $order->canSendToCourierApi()) {
                throw new \RuntimeException('Order status does not allow courier API send.');
            }

            $order = $dispatch->dispatchViaApi($order, $this->sendToCourierSlug, markDispatched: false);

            $this->bulkSendRows[$nextId]['status'] = 'success';
            $this->bulkSendRows[$nextId]['tracker'] = (string) $order->courier_tracker;
            $this->bulkSendRows[$nextId]['message'] = 'Tracking: '.$order->courier_tracker;

            $this->selected = array_values(array_diff($this->selected, [$nextId]));
        } catch (\Throwable $e) {
            $this->bulkSendRows[$nextId]['status'] = 'failed';
            $this->bulkSendRows[$nextId]['message'] = $e->getMessage();
        }

        $hasPending = collect($this->bulkSendRows)->contains(fn (array $row) => ($row['status'] ?? '') === 'pending');

        if ($hasPending) {
            $this->js('setTimeout(() => $wire.dispatchNextSelected(), 50)');
        } else {
            $this->bulkSending = false;
        }
    }

    private function pageOrderIds(): array
    {
        return $this->filteredOrdersQuery()
            ->forPage($this->getPage(), 20)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function filteredOrdersQuery(bool $applyBreakdownFilter = true): Builder
    {
        $query = AdminOrderSegment::apply(
            Order::query()
                ->when($this->search !== '', function ($q) {
                    $term = '%'.$this->search.'%';
                    $q->where(function ($inner) use ($term) {
                        $inner->where('order_number', 'like', $term)
                            ->orWhere('name', 'like', $term)
                            ->orWhere('phone', 'like', $term);
                    });
                }),
            $this->segment
        );

        $this->applyDateRangeFilter($query);

        if ($applyBreakdownFilter && $this->segment === 'dispatched') {
            $this->applyDispatchBreakdownFilter($query);
        }

        // Dispatched: newest dispatch date first (for date grouping).
        // Other segments: newest order date first.
        if ($this->segment === 'dispatched') {
            return $query->orderByDesc('dispatch_date')->orderByDesc('id');
        }

        return $query->latest('placed_at')->latest('id');
    }

    private function applyDispatchBreakdownFilter(Builder $query): void
    {
        $date = $this->normalizedDate($this->dispatchDateFilter);
        if ($date !== '') {
            $start = Carbon::createFromFormat('Y-m-d', $date, 'Asia/Dhaka')->startOfDay()->timezone('UTC');
            $end = Carbon::createFromFormat('Y-m-d', $date, 'Asia/Dhaka')->endOfDay()->timezone('UTC');

            $query->where(function (Builder $q) use ($start, $end) {
                $q->whereBetween('dispatch_date', [$start, $end])
                    ->orWhere(function (Builder $fallback) use ($start, $end) {
                        $fallback->whereNull('dispatch_date')
                            ->whereBetween('placed_at', [$start, $end]);
                    });
            });
        }

        $category = trim($this->dispatchCategoryFilter);
        if ($category === 'none') {
            $query->where(function (Builder $q) {
                $q->whereDoesntHave('items')
                    ->orWhereHas('items', function (Builder $itemQ) {
                        $itemQ->whereNull('product_id')
                            ->orWhereHas('product', fn (Builder $p) => $p->whereNull('category_id'));
                    });
            });
        } elseif ($category !== '' && ctype_digit($category)) {
            $categoryId = (int) $category;
            $query->whereHas('items.product', fn (Builder $p) => $p->where('category_id', $categoryId));
        }
    }

    private function applyDateRangeFilter(Builder $query): void
    {
        $column = $this->segment === 'dispatched' ? 'dispatch_date' : 'placed_at';
        $from = $this->normalizedDate($this->dateFrom);
        $to = $this->normalizedDate($this->dateTo);

        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        // Bounds are Asia/Dhaka calendar days; store/compare as UTC instants.
        if ($from !== '') {
            $query->where(
                $column,
                '>=',
                Carbon::createFromFormat('Y-m-d', $from, 'Asia/Dhaka')->startOfDay()->timezone('UTC'),
            );
        }

        if ($to !== '') {
            $query->where(
                $column,
                '<=',
                Carbon::createFromFormat('Y-m-d', $to, 'Asia/Dhaka')->endOfDay()->timezone('UTC'),
            );
        }
    }

    /**
     * Order counts keyed by Asia/Dhaka calendar date (Y-m-d) for New / Dispatched groupings.
     *
     * @return array<string, int>
     */
    private function dateGroupCounts(): array
    {
        if (! in_array($this->segment, ['new', 'dispatched'], true)) {
            return [];
        }

        $column = $this->segment === 'dispatched' ? 'dispatch_date' : 'placed_at';
        $driver = DB::connection()->getDriverName();

        $dateExpr = match ($driver) {
            'sqlite' => "COALESCE(strftime('%Y-%m-%d', datetime({$column}, '+6 hours')), '_none')",
            default => "IFNULL(DATE(DATE_ADD({$column}, INTERVAL 6 HOUR)), '_none')",
        };

        return $this->filteredOrdersQuery()
            ->reorder()
            ->toBase()
            ->selectRaw("{$dateExpr} as date_group, COUNT(*) as aggregate")
            ->groupBy('date_group')
            ->pluck('aggregate', 'date_group')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    public function updatedPage(): void
    {
        $this->closeProductImage();
        $this->courierLiveStatuses = [];
    }

    /**
     * Drop live statuses so the tracking chips spin and AJAX refetches.
     * Does not call courier APIs — those run outside Livewire.
     */
    public function clearCourierLiveStatuses(): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->courierLiveStatuses = [];
    }

    /**
     * Apply statuses fetched by admin-courier-live.js. Do not bump listRevision:
     * that remounts the list and would restart the fetch loop.
     *
     * @param  array<int|string, mixed>  $statuses
     */
    public function applyCourierLiveStatuses(array $statuses): void
    {
        AdminAccess::ensureStaffAdmin();

        foreach ($statuses as $orderId => $status) {
            $id = (int) $orderId;

            if ($id <= 0) {
                continue;
            }

            $this->courierLiveStatuses[$id] = is_string($status) && $status !== ''
                ? $status
                : null;
        }
    }

    /**
     * Stop the spinner for IDs whose AJAX fetch failed or timed out.
     *
     * @param  list<int|string>  $orderIds
     */
    public function settleCourierLiveStatuses(array $orderIds): void
    {
        AdminAccess::ensureStaffAdmin();

        foreach ($orderIds as $orderId) {
            $id = (int) $orderId;

            if ($id <= 0 || array_key_exists($id, $this->courierLiveStatuses)) {
                continue;
            }

            $this->courierLiveStatuses[$id] = null;
        }
    }

    public function render(CourierApiRegistry $courierRegistry, CourierTrackingService $tracking)
    {
        $itemColumns = 'id,order_id,name,quantity,product_image,product_id,purchase_price,unit_cost';

        if ($this->segment === 'return-pending') {
            $itemColumns .= ',returned_quantity,to_be_returned,return_received';
        }

        $with = [
            'courier:id,name,slug,cod_percentage',
            'createdBy:id,name',
            'channelConversation:id,channel,customer_name,last_inbound_at',
            'items:'.$itemColumns,
            'adjustments:id,order_id,type,label,amount,sort_order',
            'paymentTransactions:id,order_id,method,amount,status,kind,received_by',
            'exchangeOf:id,order_number',
            'replacements:id,order_number,exchange_of_order_id',
        ];

        $showCourierTracking = AdminOrderSegment::showsCourierTracking($this->segment);
        $liveCourierRefresh = AdminOrderSegment::refreshesLiveCourierTracking($this->segment);
        $courierApiAvailable = $courierRegistry->configuredSlugs() !== [];
        $pollLiveCourier = $liveCourierRefresh && $courierApiAvailable && ! AdminAccess::isModeratorOnly();
        $loadCourierLogs = $showCourierTracking || $this->segment === 'all';

        if ($loadCourierLogs) {
            $with[] = 'courierLogs';
        }

        $orders = $this->filteredOrdersQuery()
            ->with($with)
            ->simplePaginate(20);

        $selectedIds = $this->selected;
        $selectedCount = count($selectedIds);
        $selectedTotal = $selectedCount > 0
            ? (float) Order::query()->whereIn('id', $selectedIds)->sum('total')
            : 0.0;
        $pageOrderIds = $orders->pluck('id')->map(fn ($id) => (int) $id)->all();
        $isPageFullySelected = $pageOrderIds !== []
            && count(array_intersect($pageOrderIds, $selectedIds)) === count($pageOrderIds);

        $apiCouriers = Courier::query()
            ->where('is_active', true)
            ->whereIn('slug', $courierRegistry->configuredSlugs())
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $dispatchCouriers = Courier::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'is_default']);

        $trackingByOrder = [];
        $courierLivePendingIds = [];

        if ($loadCourierLogs) {
            foreach ($orders as $order) {
                if (! $showCourierTracking && ! $order->hasCourierTracking()) {
                    continue;
                }

                $pending = $pollLiveCourier && ! array_key_exists($order->id, $this->courierLiveStatuses);
                $live = ($pollLiveCourier && ! $pending)
                    ? ($this->courierLiveStatuses[$order->id] ?? null)
                    : null;
                $trackingByOrder[$order->id] = [
                    'status' => $tracking->displayStatus($order, is_string($live) ? $live : null),
                    'events' => $tracking->eventsFromLoadedLogs($order),
                    'pending' => $pending,
                ];

                if ($pending) {
                    $courierLivePendingIds[] = (int) $order->id;
                }
            }
        }

        $openNewByOrderId = $this->segment === 'draft-ai'
            ? app(OpenNewOrderFinder::class)->mapForOrders($orders->getCollection())
            : [];

        $customerRiskByOrderId = in_array($this->segment, ['new', 'draft-ai', 'all'], true)
            ? app(CustomerOrderRiskService::class)->summarizeForOrders($orders->getCollection())
            : [];

        return view('livewire.admin.admin-orders', [
            'orders' => $orders,
            'openNewByOrderId' => $openNewByOrderId,
            'customerRiskByOrderId' => $customerRiskByOrderId,
            'segment' => $this->segment,
            'segmentLabel' => AdminOrderSegment::label($this->segment),
            'segments' => AdminOrderSegment::SEGMENTS,
            'showCourierTracking' => $showCourierTracking,
            'liveCourierRefresh' => $liveCourierRefresh,
            'isPageFullySelected' => $isPageFullySelected,
            'selectedIds' => $selectedIds,
            'selectedCount' => $selectedCount,
            'selectedTotal' => $selectedTotal,
            'apiCouriers' => $apiCouriers,
            'dispatchCouriers' => $dispatchCouriers,
            'trackingByOrder' => $trackingByOrder,
            'courierApiAvailable' => $courierApiAvailable,
            'courierLivePending' => $courierLivePendingIds !== [],
            'courierLivePendingIds' => $courierLivePendingIds,
            'readOnly' => AdminAccess::isModeratorOnly(),
            'dateGroupCounts' => $this->dateGroupCounts(),
            'dispatchBreakdown' => ($this->segment === 'dispatched' && $this->showDispatchBreakdown)
                ? $this->dispatchBreakdownData()
                : null,
        ])->title(AdminOrderSegment::label($this->segment).' Orders');
    }

    public function toggleDispatchBreakdown(): void
    {
        if ($this->segment !== 'dispatched') {
            return;
        }

        $this->showDispatchBreakdown = ! $this->showDispatchBreakdown;
    }

    public function filterByDispatchBreakdown(string $date, string $category = ''): void
    {
        if ($this->segment !== 'dispatched') {
            return;
        }

        if ($this->dispatchDateFilter === $date && $this->dispatchCategoryFilter === $category) {
            $this->clearDispatchBreakdownFilter();

            return;
        }

        $this->dispatchDateFilter = $date;
        $this->dispatchCategoryFilter = $category;
        $this->resetPage();
    }

    public function clearDispatchBreakdownFilter(): void
    {
        $this->dispatchDateFilter = '';
        $this->dispatchCategoryFilter = '';
        $this->resetPage();
    }

    /**
     * @return array{
     *     days: list<array{
     *         date: string,
     *         label: string,
     *         order_qty: int,
     *         item_qty: int,
     *         order_value: float,
     *         categories: list<array{category_id: ?int, name: string, order_qty: int, item_qty: int, order_value: float}>
     *     }>,
     *     totals: array{order_qty: int, item_qty: int, order_value: float}
     * }
     */
    private function dispatchBreakdownData(): array
    {
        $orders = $this->filteredOrdersQuery(false)
            ->with(['items:id,order_id,product_id,quantity,line_total', 'items.product:id,category_id', 'items.product.category:id,name'])
            ->get(['id', 'dispatch_date', 'placed_at', 'subtotal', 'total']);

        $byDate = [];
        $totals = ['order_qty' => 0, 'item_qty' => 0, 'order_value' => 0.0];

        foreach ($orders as $order) {
            $carbon = ($order->dispatch_date ?? $order->placed_at)?->copy()->timezone('Asia/Dhaka');
            $dateKey = $carbon ? $carbon->format('Y-m-d') : 'unknown';
            $label = $carbon ? $carbon->format('d M') : 'Unknown';

            if (! isset($byDate[$dateKey])) {
                $byDate[$dateKey] = [
                    'date' => $dateKey,
                    'label' => $label,
                    'order_qty' => 0,
                    'item_qty' => 0,
                    'order_value' => 0.0,
                    'categories' => [],
                ];
            }

            $byDate[$dateKey]['order_qty']++;
            $totals['order_qty']++;

            if ($order->items->isEmpty()) {
                $fallbackValue = (float) ($order->subtotal > 0 ? $order->subtotal : $order->total);
                $byDate[$dateKey]['order_value'] += $fallbackValue;
                $totals['order_value'] += $fallbackValue;

                if (! isset($byDate[$dateKey]['categories']['none'])) {
                    $byDate[$dateKey]['categories']['none'] = [
                        'category_id' => null,
                        'name' => 'Uncategorized',
                        'order_qty' => 0,
                        'item_qty' => 0,
                        'order_value' => 0.0,
                    ];
                }

                $byDate[$dateKey]['categories']['none']['order_qty']++;
                $byDate[$dateKey]['categories']['none']['order_value'] += $fallbackValue;

                continue;
            }

            $seenCategoriesForOrder = [];

            foreach ($order->items as $item) {
                $qty = max(0, (int) $item->quantity);
                $lineTotal = (float) $item->line_total;
                $catId = $item->product?->category_id ? (int) $item->product->category_id : null;
                $catKey = $catId !== null ? (string) $catId : 'none';
                $catName = $item->product?->category?->name ?? 'Uncategorized';

                $byDate[$dateKey]['item_qty'] += $qty;
                $byDate[$dateKey]['order_value'] += $lineTotal;
                $totals['item_qty'] += $qty;
                $totals['order_value'] += $lineTotal;

                if (! isset($byDate[$dateKey]['categories'][$catKey])) {
                    $byDate[$dateKey]['categories'][$catKey] = [
                        'category_id' => $catId,
                        'name' => $catName,
                        'order_qty' => 0,
                        'item_qty' => 0,
                        'order_value' => 0.0,
                    ];
                }

                if (! isset($seenCategoriesForOrder[$catKey])) {
                    $byDate[$dateKey]['categories'][$catKey]['order_qty']++;
                    $seenCategoriesForOrder[$catKey] = true;
                }

                $byDate[$dateKey]['categories'][$catKey]['item_qty'] += $qty;
                $byDate[$dateKey]['categories'][$catKey]['order_value'] += $lineTotal;
            }
        }

        krsort($byDate);

        $days = [];
        foreach ($byDate as $day) {
            $cats = array_values($day['categories']);
            usort($cats, static fn (array $a, array $b): int => $b['order_value'] <=> $a['order_value']);
            $day['categories'] = $cats;
            $days[] = $day;
        }

        return [
            'days' => $days,
            'totals' => $totals,
        ];
    }
}
