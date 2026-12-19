<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductTag;
use App\Services\Channels\ChannelOrderDraftCatcher;
use App\Services\Channels\ChannelReplyService;
use App\Services\Channels\InboxDeliveryChargeAutomationService;
use App\Services\Channels\InboxMultiProductTotalAutomationService;
use App\Services\Channels\InboxOrderProcessAutomationService;
use App\Services\Channels\InboxPaymentNumberAutomationService;
use App\Services\Channels\InboxProductQaAutomationService;
use App\Services\Channels\InboxStockAvailabilityAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class InboxSmartAutomationsTest extends TestCase
{
    use RefreshDatabase;

    private function createConversation(): ChannelConversation
    {
        return ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-smart-'.uniqid(),
            'customer_name' => 'Smart Customer',
            'last_inbound_at' => now(),
        ]);
    }

    private function mockReplyCapture(array &$sentBodies): void
    {
        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldReceive('sendText')
            ->andReturnUsing(function ($conv, $body, $force = false, $replyTo = null) use (&$sentBodies): array {
                $sentBodies[] = $body;
                $stored = ChannelMessage::query()->create([
                    'channel_conversation_id' => $conv->id,
                    'direction' => ChannelMessage::DIRECTION_OUTBOUND,
                    'reply_to_message_id' => $replyTo?->id,
                    'body' => $body,
                    'sent_at' => now(),
                ]);

                return ['ok' => true, 'message' => $stored];
            });
        $this->app->instance(ChannelReplyService::class, $replies);
    }

    public function test_out_of_stock_product_blocks_order_form_and_replies_out_of_stock(): void
    {
        $sent = [];
        $this->mockReplyCapture($sent);

        $category = Category::query()->create([
            'name' => 'Necklaces',
            'slug' => 'necklaces-stock',
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Sold Out Necklace',
            'slug' => 'sold-out-necklace',
            'price' => 800,
            'purchase_price' => 300,
            'stock_quantity' => 0,
            'is_published' => true,
        ]);

        $conversation = $this->createConversation();
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'matched_product_id' => $product->id,
            'sent_at' => now()->subMinute(),
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'অর্ডার করবো',
            'sent_at' => now(),
        ]);

        // Order process must stay silent for out-of-stock product
        $this->assertNull(app(InboxOrderProcessAutomationService::class)->reply($conversation, $inbound));

        // Stock availability service informs customer it is out of stock
        $reply = app(InboxStockAvailabilityAutomationService::class)->reply($conversation, $inbound);
        $this->assertNotNull($reply);
        $this->assertSame(InboxStockAvailabilityAutomationService::BODY_OUT_OF_STOCK, $reply->body);
    }

    public function test_dispatched_order_tracking_query_returns_public_tracking_link(): void
    {
        $sent = [];
        $this->mockReplyCapture($sent);

        $courier = Courier::query()->create([
            'name' => 'Steadfast',
            'slug' => 'steadfast',
            'is_active' => true,
        ]);

        $conversation = $this->createConversation();
        Order::query()->create([
            'order_number' => '27999',
            'channel_conversation_id' => $conversation->id,
            'courier_id' => $courier->id,
            'status' => 'dispatched',
            'courier_tracker' => 'SF998877',
            'name' => 'Smart Customer',
            'phone' => '01711000001',
            'address' => 'Dhaka',
            'total' => 900,
            'placed_at' => now()->subDay(),
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'পার্সেল কই? ট্র্যাকিং লিংক দিন',
            'sent_at' => now(),
        ]);

        $reply = app(InboxDeliveryChargeAutomationService::class)->reply($conversation, $inbound);
        $this->assertNotNull($reply);
        $this->assertStringContainsString('https://steadfast.com.bd/t/SF998877', $reply->body);
    }

    public function test_tag_powered_color_and_size_replies_use_product_tags(): void
    {
        $sent = [];
        $this->mockReplyCapture($sent);

        $category = Category::query()->create([
            'name' => 'Bangles',
            'slug' => 'bangles-tags',
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $silver = ProductTag::query()->create(['group' => 'color', 'name' => 'Silver', 'slug' => 'silver-qa']);
        $size26 = ProductTag::query()->create(['group' => 'size', 'name' => '2.6', 'slug' => 'size-26-qa']);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Silver Bangle',
            'slug' => 'silver-bangle-qa',
            'price' => 450,
            'purchase_price' => 180,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $product->tags()->attach([$silver->id, $size26->id]);

        $conversation = $this->createConversation();
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'matched_product_id' => $product->id,
            'sent_at' => now()->subMinute(),
        ]);

        $colorAsk = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'Golden colour available?',
            'sent_at' => now(),
        ]);

        $sizeAsk = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'সাইজ কেমন হবে?',
            'sent_at' => now(),
        ]);

        $service = app(InboxProductQaAutomationService::class);
        $colorReply = $service->reply($conversation, $colorAsk);
        $sizeReply = $service->reply($conversation, $sizeAsk);

        $this->assertNotNull($colorReply);
        $this->assertSame('এই প্রোডাক্টটি Silver কালারে পাওয়া যাচ্ছে।', $colorReply->body);
        $this->assertNotNull($sizeReply);
        $this->assertSame('এই প্রোডাক্টটির সাইজ: 2.6।', $sizeReply->body);
    }

    public function test_payment_number_auto_reply_sends_configured_number_and_ignores_customer_phone(): void
    {
        $sent = [];
        $this->mockReplyCapture($sent);

        InboxPaymentNumberAutomationService::saveReplyBody('বিকাশ পার্সোনাল: 01700000000');

        $conversation = $this->createConversation();
        $ask = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'বিকাশ নাম্বার দিন',
            'sent_at' => now(),
        ]);

        $reply = app(InboxPaymentNumberAutomationService::class)->reply($conversation, $ask);
        $this->assertNotNull($reply);
        $this->assertSame('বিকাশ পার্সোনাল: 01700000000', $reply->body);

        // Customer sending their own phone number must NOT trigger payment number reply
        $ownPhone = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'আমার বিকাশ নাম্বার 01711223344',
            'sent_at' => now(),
        ]);
        $this->assertNull(app(InboxPaymentNumberAutomationService::class)->reply($conversation, $ownPhone));
    }

    public function test_multi_product_total_estimator_calculates_or_hands_off_when_photo_unmatched(): void
    {
        $sent = [];
        $this->mockReplyCapture($sent);

        $category = Category::query()->create([
            'name' => 'Sets',
            'slug' => 'sets-total',
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $p1 = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Silver Nupur',
            'slug' => 'silver-nupur-total',
            'price' => 500,
            'purchase_price' => 200,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $p2 = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Brass Ring',
            'slug' => 'brass-ring-total',
            'price' => 300,
            'purchase_price' => 100,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        $conv1 = $this->createConversation();
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conv1->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'media_url' => 'https://example.com/a.jpg',
            'media_mime' => 'image/jpeg',
            'matched_product_id' => $p1->id,
            'sent_at' => now()->subMinutes(2),
        ]);
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conv1->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'media_url' => 'https://example.com/b.jpg',
            'media_mime' => 'image/jpeg',
            'matched_product_id' => $p2->id,
            'sent_at' => now()->subMinute(),
        ]);
        $ask1 = ChannelMessage::query()->create([
            'channel_conversation_id' => $conv1->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'সবগুলো মিলে মোট কত?',
            'sent_at' => now(),
        ]);

        $reply1 = app(InboxMultiProductTotalAutomationService::class)->reply($conv1, $ask1);
        $this->assertNotNull($reply1);
        $this->assertStringContainsString('Silver Nupur (1টি) — ৳500', $reply1->body);
        $this->assertStringContainsString('Brass Ring (1টি) — ৳300', $reply1->body);
        $this->assertStringContainsString('৳800', $reply1->body);

        // If any photo is unmatched, politely defer to manual review
        $conv2 = $this->createConversation();
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conv2->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'media_url' => 'https://example.com/a.jpg',
            'media_mime' => 'image/jpeg',
            'matched_product_id' => $p1->id,
            'sent_at' => now()->subMinutes(2),
        ]);
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conv2->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'media_url' => 'https://example.com/unmatched.jpg',
            'media_mime' => 'image/jpeg',
            'matched_product_id' => null,
            'sent_at' => now()->subMinute(),
        ]);
        $ask2 = ChannelMessage::query()->create([
            'channel_conversation_id' => $conv2->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'মোট কত?',
            'sent_at' => now(),
        ]);

        $reply2 = app(InboxMultiProductTotalAutomationService::class)->reply($conv2, $ask2);
        $this->assertNotNull($reply2);
        $this->assertSame(InboxMultiProductTotalAutomationService::BODY_MANUAL_CHECK, $reply2->body);
    }

    public function test_tiered_steadfast_record_thresholds(): void
    {
        // 0 orders -> not bad
        $this->assertFalse(ChannelOrderDraftCatcher::evaluateSteadfastRecord(['total_delivered' => 0, 'total_cancelled' => 0])['is_bad']);

        // 1-3 orders: 66% minimum (2/3 = 66% ok, 1/3 = 33% bad)
        $this->assertFalse(ChannelOrderDraftCatcher::evaluateSteadfastRecord(['total_delivered' => 2, 'total_cancelled' => 1])['is_bad']);
        $this->assertTrue(ChannelOrderDraftCatcher::evaluateSteadfastRecord(['total_delivered' => 1, 'total_cancelled' => 2])['is_bad']);

        // 4-6 orders: 75% minimum (3/4 = 75% ok, 3/5 = 60% bad)
        $this->assertFalse(ChannelOrderDraftCatcher::evaluateSteadfastRecord(['total_delivered' => 3, 'total_cancelled' => 1])['is_bad']);
        $this->assertTrue(ChannelOrderDraftCatcher::evaluateSteadfastRecord(['total_delivered' => 3, 'total_cancelled' => 2])['is_bad']);

        // 7-10 orders: 80% minimum (8/10 = 80% ok, 7/10 = 70% bad)
        $this->assertFalse(ChannelOrderDraftCatcher::evaluateSteadfastRecord(['total_delivered' => 8, 'total_cancelled' => 2])['is_bad']);
        $this->assertTrue(ChannelOrderDraftCatcher::evaluateSteadfastRecord(['total_delivered' => 7, 'total_cancelled' => 3])['is_bad']);

        // 11+ orders: 90% minimum (10/11 = 90% ok, 9/11 = 81% bad)
        $this->assertFalse(ChannelOrderDraftCatcher::evaluateSteadfastRecord(['total_delivered' => 10, 'total_cancelled' => 1])['is_bad']);
        $this->assertTrue(ChannelOrderDraftCatcher::evaluateSteadfastRecord(['total_delivered' => 9, 'total_cancelled' => 2])['is_bad']);
    }
}
