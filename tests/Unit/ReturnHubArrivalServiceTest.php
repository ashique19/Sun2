<?php

namespace Tests\Unit;

use App\Models\AdminAttentionItem;
use App\Models\CourierData;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Services\Admin\ReturnHubArrivalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReturnHubArrivalServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): ReturnHubArrivalService
    {
        return app(ReturnHubArrivalService::class);
    }

    private function returnPendingOrder(array $overrides = []): Order
    {
        $order = Order::query()->create(array_merge([
            'order_number' => 'RH-'.uniqid(),
            'name' => 'Return Customer',
            'phone' => '01710000001',
            'address' => 'Dhaka',
            'status' => 'returned',
            'subtotal' => 1000,
            'total' => 1000,
            'has_return' => true,
            'placed_at' => now()->subDay(),
        ], $overrides));

        OrderProduct::query()->create([
            'order_id' => $order->id,
            'name' => 'Sample Saree',
            'quantity' => 1,
            'returned_quantity' => 1,
            'to_be_returned' => true,
            'return_received' => false,
            'price' => 1000,
            'purchase_price' => 400,
            'line_total' => 1000,
        ]);

        return $order->fresh(['items']);
    }

    #[Test]
    public function detects_rampura_hub_arrival_message(): void
    {
        $service = $this->service();

        $this->assertTrue($service->isHubArrivalMessage('Consignment has been received at RAMPURA.'));
        $this->assertTrue($service->isHubArrivalMessage('consignment has been received at rampura hub'));
        $this->assertFalse($service->isHubArrivalMessage('Consignment has been received at RAMPURA SORTING CENTER.'));
        $this->assertFalse($service->isHubArrivalMessage('Consignment is in transit to RAMPURA.'));
        $this->assertFalse($service->isHubArrivalMessage('Delivered successfully'));
    }

    #[Test]
    public function observe_message_stamps_only_return_pending_orders(): void
    {
        $pending = $this->returnPendingOrder();
        $plain = $this->returnPendingOrder([
            'order_number' => 'RH-PLAIN',
            'has_return' => false,
            'status' => 'delivered',
        ]);
        $plain->items()->update(['returned_quantity' => 0, 'to_be_returned' => false]);

        $this->assertTrue($this->service()->observeMessage(
            $pending,
            'Consignment has been received at RAMPURA.',
            '2026-08-01 10:00:00',
        ));
        $this->assertFalse($this->service()->observeMessage(
            $plain->fresh(),
            'Consignment has been received at RAMPURA.',
        ));

        $this->assertNotNull($pending->fresh()->return_hub_arrived_at);
        $this->assertNull($plain->fresh()->return_hub_arrived_at);
    }

    #[Test]
    public function observe_message_auto_flags_linked_exchange_original_then_stamps(): void
    {
        $original = Order::query()->create([
            'order_number' => 'RH-EX-ORIG',
            'name' => 'Exchange Original',
            'phone' => '01710000021',
            'address' => 'Dhaka',
            'status' => 'delivered',
            'subtotal' => 1000,
            'total' => 1000,
            'has_return' => false,
            'placed_at' => now()->subDay(),
        ]);
        OrderProduct::query()->create([
            'order_id' => $original->id,
            'name' => 'Dress',
            'quantity' => 1,
            'price' => 1000,
            'purchase_price' => 400,
            'line_total' => 1000,
        ]);

        Order::query()->create([
            'order_number' => 'RH-EX-REP',
            'name' => 'Exchange Original',
            'phone' => '01710000021',
            'address' => '[EXCHANGE PARCEL] Dhaka',
            'status' => 'dispatched',
            'subtotal' => 0,
            'total' => 0,
            'is_replacement' => true,
            'exchange_of_order_id' => $original->id,
            'has_return' => false,
            'placed_at' => now(),
            'dispatch_date' => now(),
        ]);

        $this->assertTrue($this->service()->observeMessage(
            $original->fresh(),
            'Consignment has been received at RAMPURA.',
        ));

        $original->refresh();
        $this->assertTrue((bool) $original->has_return);
        $this->assertNotNull($original->return_hub_arrived_at);
    }

    #[Test]
    public function sync_from_courier_logs_backfills_existing_webhook_data(): void
    {
        $order = $this->returnPendingOrder();

        CourierData::query()->create([
            'order_id' => $order->id,
            'courier_id' => null,
            'api_data' => [
                'notification_type' => 'tracking_update',
                'tracking_message' => 'Consignment has been received at RAMPURA.',
                'updated_at' => '2026-08-01 12:30:00',
            ],
            'created_at' => now(),
        ]);

        $this->assertTrue($this->service()->syncFromCourierLogs($order->fresh()));
        $this->assertNotNull($order->fresh()->return_hub_arrived_at);

        $awaiting = $this->service()->ordersAwaitingReceive();
        $this->assertTrue($awaiting->contains('id', $order->id));
    }

    #[Test]
    public function should_auto_flag_partial_attention_and_cancelled_but_not_plain_delivered(): void
    {
        $partial = $this->returnPendingOrder([
            'order_number' => 'RH-PARTIAL-FLAG',
            'has_return' => false,
            'status' => 'dispatched',
        ]);
        $partial->items()->update(['returned_quantity' => 0, 'to_be_returned' => false]);

        $this->assertFalse($this->service()->shouldAutoFlagReturnPending($partial->fresh(['items'])));

        AdminAttentionItem::query()->create([
            'order_id' => $partial->id,
            'issue_type' => AdminAttentionItem::ISSUE_TYPE_COD_MISMATCH,
            'title' => 'Partial delivery',
            'description' => 'Partial',
            'data' => ['is_partial_delivery' => true],
        ]);

        $this->assertTrue($this->service()->shouldAutoFlagReturnPending($partial->fresh(['items'])));

        $plain = $this->returnPendingOrder([
            'order_number' => 'RH-PLAIN-FLAG',
            'has_return' => false,
            'status' => 'delivered',
        ]);
        $plain->items()->update(['returned_quantity' => 0, 'to_be_returned' => false]);
        $this->assertFalse($this->service()->shouldAutoFlagReturnPending($plain->fresh(['items'])));
    }

    #[Test]
    public function orders_awaiting_receive_includes_exchange_hr_without_returned_qty(): void
    {
        $order = Order::query()->create([
            'order_number' => 'RH-EXCHANGE',
            'name' => 'Exchange Customer',
            'phone' => '01710000011',
            'address' => '[EXCHANGE PARCEL] Dhaka',
            'status' => 'new',
            'subtotal' => 800,
            'total' => 800,
            'has_return' => true,
            'is_replacement' => true,
            'placed_at' => now()->subDay(),
        ]);

        OrderProduct::query()->create([
            'order_id' => $order->id,
            'name' => 'Exchange Saree',
            'quantity' => 1,
            'returned_quantity' => 0,
            'to_be_returned' => false,
            'return_received' => false,
            'price' => 800,
            'purchase_price' => 300,
            'line_total' => 800,
        ]);

        CourierData::query()->create([
            'order_id' => $order->id,
            'courier_id' => null,
            'api_data' => [
                'notification_type' => 'tracking_update',
                'tracking_message' => 'Consignment has been received at RAMPURA.',
                'updated_at' => now()->toDateTimeString(),
            ],
            'created_at' => now(),
        ]);

        $awaiting = $this->service()->ordersAwaitingReceive();

        $this->assertTrue($awaiting->contains('id', $order->id));
        $this->assertNotNull($order->fresh()->return_hub_arrived_at);
    }

    #[Test]
    public function counts_parcels_arrived_at_hub_and_on_the_way(): void
    {
        $arrived = $this->returnPendingOrder(['order_number' => 'RH-AT-HUB']);
        $arrived->forceFill(['return_hub_arrived_at' => now()])->save();
        $this->returnPendingOrder(['order_number' => 'RH-ON-WAY-1']);
        $this->returnPendingOrder(['order_number' => 'RH-ON-WAY-2']);

        $this->assertSame(1, $this->service()->countArrivedAtHub());
        $this->assertSame(2, $this->service()->countOnTheWay());
    }

    #[Test]
    public function detects_steadfast_return_status_rider_assigned_payload(): void
    {
        $service = $this->service();

        $this->assertTrue($service->isHubArrivalMessage(
            'Consignment Return status has been updated to Rider Assigned'
        ));
        $this->assertTrue($service->isHubArrivalPayload([
            'notification_type' => 'tracking_update',
            'original_notification_type' => 'return_status',
            'return_status' => 'assigned',
            'tracking_message' => 'Consignment Return status has been updated to Rider Assigned',
        ]));
        $this->assertFalse($service->isHubArrivalPayload([
            'notification_type' => 'tracking_update',
            'original_notification_type' => 'return_status',
            'return_status' => 'pending',
            'tracking_message' => 'Consignment Return status has been updated to Pending',
        ]));
    }

    #[Test]
    public function exchange_parcel_with_return_status_assigned_log_appears_in_orders_awaiting_receive(): void
    {
        $order = Order::query()->create([
            'order_number' => '27795',
            'name' => 'Exchange Customer',
            'phone' => '01700000001',
            'address' => 'Dhaka',
            'status' => 'delivered',
            'subtotal' => 800,
            'total' => 800,
            'has_return' => true,
            'is_replacement' => true,
            'placed_at' => now()->subDay(),
        ]);

        CourierData::query()->create([
            'order_id' => $order->id,
            'courier_id' => null,
            'api_data' => [
                'notification_type' => 'tracking_update',
                'original_notification_type' => 'return_status',
                'consignment_id' => 327408874,
                'invoice' => '27795',
                'tracking_id' => 'SFR261130STEED8D7BBD',
                'updated_at' => '2026-12-04 09:22:10',
                'return_status' => 'assigned',
                'tracking_message' => 'Consignment Return status has been updated to Rider Assigned',
            ],
            'created_at' => now(),
        ]);

        $awaiting = $this->service()->ordersAwaitingReceive();

        $this->assertTrue($awaiting->contains('id', $order->id));
        $this->assertNotNull($order->fresh()->return_hub_arrived_at);
    }

    #[Test]
    public function linked_replacement_return_status_routes_hub_arrival_to_original_without_duplicating_return_pending(): void
    {
        $original = Order::query()->create([
            'order_number' => '27700',
            'name' => 'Exchange Customer',
            'phone' => '01700000002',
            'address' => 'Dhaka',
            'status' => 'delivered',
            'subtotal' => 800,
            'total' => 800,
            'has_return' => true,
            'placed_at' => now()->subDays(5),
        ]);

        $replacement = Order::query()->create([
            'order_number' => '27795',
            'name' => 'Exchange Customer',
            'phone' => '01700000002',
            'address' => 'Dhaka',
            'status' => 'delivered',
            'subtotal' => 0,
            'total' => 0,
            'has_return' => false,
            'is_replacement' => true,
            'exchange_of_order_id' => $original->id,
            'placed_at' => now()->subDay(),
        ]);

        $observed = $this->service()->observeMessage(
            $replacement,
            'Consignment Return status has been updated to Rider Assigned',
            '2026-12-04 09:22:10',
            [
                'notification_type' => 'tracking_update',
                'original_notification_type' => 'return_status',
                'return_status' => 'assigned',
                'tracking_message' => 'Consignment Return status has been updated to Rider Assigned',
            ],
        );

        $this->assertTrue($observed);
        $this->assertNotNull($original->fresh()->return_hub_arrived_at);
        $this->assertFalse((bool) $replacement->fresh()->has_return);
        $this->assertNull($replacement->fresh()->return_hub_arrived_at);
    }
}
