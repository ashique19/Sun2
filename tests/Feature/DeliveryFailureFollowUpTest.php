<?php

namespace Tests\Feature;

use App\Models\ChannelConversation;
use App\Models\Courier;
use App\Models\Order;
use App\Services\Channels\DeliveryFailureFollowUpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeliveryFailureFollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'facebook.messenger.page_access_token' => 'test-page-token',
            'facebook.graph_version' => 'v25.0',
        ]);
    }

    private function createDispatchedOrder(?Carbon $lastInboundAt = null): Order
    {
        $courier = Courier::query()->create([
            'name' => 'SteadFast',
            'slug' => 'steadfast',
            'is_active' => true,
        ]);

        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-'.uniqid(),
            'customer_name' => 'Test Customer',
            'last_inbound_at' => $lastInboundAt ?? now()->subHours(30),
        ]);

        return Order::query()->create([
            'order_number' => 'ORD-'.random_int(10000, 99999),
            'name' => 'Test Customer',
            'phone' => '01711112222',
            'address' => 'Dhaka',
            'status' => 'dispatched',
            'courier_id' => $courier->id,
            'courier_tracker' => 'SF123456',
            'channel_conversation_id' => $conversation->id,
            'dispatch_date' => now()->subDay(),
            'subtotal' => 1000,
            'delivery_charge' => 80,
            'total' => 1080,
            'placed_at' => now()->subDays(2),
        ])->load(['channelConversation', 'courier']);
    }

    public function test_unreachable_tracking_sends_callback_message_with_tracking_link_via_post_purchase_tag(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['message_id' => 'm_unreach_1'], 200),
        ]);

        $order = $this->createDispatchedOrder();
        $bdNoon = Carbon::create(2026, 12, 15, 12, 0, 0, 'Asia/Dhaka');

        $result = app(DeliveryFailureFollowUpService::class)
            ->notify($order, 'Customer phone switched off / unreachable', false, $bdNoon);

        $this->assertTrue($result['ok']);
        $this->assertSame(DeliveryFailureFollowUpService::KIND_UNREACHABLE, $result['kind']);

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();
            $text = (string) ($data['message']['text'] ?? '');

            return ($data['messaging_type'] ?? null) === 'MESSAGE_TAG'
                && ($data['tag'] ?? null) === 'POST_PURCHASE_UPDATE'
                && str_contains($text, 'ডেলিভারি বয় আপনাকে ফোন করে পাচ্ছে না। কলব্যাক করুন প্লিজ।')
                && str_contains($text, 'https://steadfast.com.bd/t/SF123456');
        });
    }

    public function test_rescheduled_tracking_sends_failed_attempt_message_with_tracking_link(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['message_id' => 'm_resched_1'], 200),
        ]);

        $order = $this->createDispatchedOrder();
        $bdNoon = Carbon::create(2026, 12, 15, 14, 0, 0, 'Asia/Dhaka');

        $result = app(DeliveryFailureFollowUpService::class)
            ->notify($order, 'Customer requested reschedule for tomorrow', false, $bdNoon);

        $this->assertTrue($result['ok']);
        $this->assertSame(DeliveryFailureFollowUpService::KIND_RESCHEDULED, $result['kind']);

        Http::assertSent(function (Request $request): bool {
            $text = (string) ($request->data()['message']['text'] ?? '');

            return str_contains($text, 'আজকে ডেলিভারির চেষ্টা ব্যার্থ হয়েছে। বিস্তারিত নিচের কুরিয়ার লিংকে...')
                && str_contains($text, 'https://steadfast.com.bd/t/SF123456');
        });
    }

    public function test_skips_outside_11am_to_11pm_bd_time_and_within_12h_cooldown(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['message_id' => 'm_skip_1'], 200),
        ]);

        $order = $this->createDispatchedOrder();
        $bdMorning = Carbon::create(2026, 12, 15, 9, 30, 0, 'Asia/Dhaka');

        $morningResult = app(DeliveryFailureFollowUpService::class)
            ->notify($order, 'Customer unreachable', false, $bdMorning);
        $this->assertFalse($morningResult['ok']);
        $this->assertTrue($morningResult['skipped']);

        $bdNoon = Carbon::create(2026, 12, 15, 12, 0, 0, 'Asia/Dhaka');
        $first = app(DeliveryFailureFollowUpService::class)
            ->notify($order, 'Customer unreachable', false, $bdNoon);
        $this->assertTrue($first['ok']);

        $this->assertDatabaseHas('admin_attention_items', [
            'title' => "Delivery failed: Order #{$order->order_number}",
        ]);

        $secondWithin12h = app(DeliveryFailureFollowUpService::class)
            ->notify($order, 'Customer unreachable', false, $bdNoon->copy()->addHours(4));
        $this->assertFalse($secondWithin12h['ok']);
        $this->assertTrue($secondWithin12h['skipped']);
    }

    public function test_skips_when_customer_replied_within_12_hours(): void
    {
        Http::fake();

        $bdNoon = Carbon::create(2026, 12, 15, 12, 0, 0, 'Asia/Dhaka');
        $order = $this->createDispatchedOrder($bdNoon->copy()->subHours(5));

        $result = app(DeliveryFailureFollowUpService::class)
            ->notify($order, 'Customer unreachable', false, $bdNoon);

        $this->assertFalse($result['ok']);
        $this->assertTrue($result['skipped']);
        Http::assertNothingSent();
    }
}
