<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Channels\ChannelReplyService;
use App\Services\Channels\InboxEarringIncludedAutomationService;
use App\Services\Channels\InboxPriceQueryAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class InboxEarringIncludedAutomationTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(string $priceUnit): Product
    {
        $category = Category::query()->create([
            'name' => 'Necklace '.uniqid(),
            'slug' => 'necklace-'.uniqid(),
            'is_homepage' => true,
            'is_active' => true,
        ]);

        return Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Silver Necklace '.uniqid(),
            'slug' => 'silver-necklace-'.uniqid(),
            'price' => 1100,
            'purchase_price' => 500,
            'price_unit' => $priceUnit,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
    }

    private function createConversation(): ChannelConversation
    {
        return ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'ext-'.uniqid(),
            'customer_name' => 'Tripura Dip Dijital',
            'last_inbound_at' => now(),
        ]);
    }

    public function test_replies_yes_when_price_unit_is_mala_plus_dul(): void
    {
        $product = $this->createProduct('মালা+দুল');
        $conversation = $this->createConversation();

        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => null,
            'matched_product_id' => $product->id,
            'sent_at' => now()->subMinute(),
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'কানের দুল সহ না কি',
            'sent_at' => now(),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldReceive('sendText')
            ->once()
            ->withArgs(function ($conv, $body, $human, $replyTo) use ($conversation, $inbound): bool {
                return $conv->id === $conversation->id
                    && $body === InboxEarringIncludedAutomationService::BODY_YES
                    && $human === false
                    && $replyTo?->id === $inbound->id;
            })
            ->andReturnUsing(function () use ($conversation, $inbound): array {
                $stored = ChannelMessage::query()->create([
                    'channel_conversation_id' => $conversation->id,
                    'direction' => ChannelMessage::DIRECTION_OUTBOUND,
                    'reply_to_message_id' => $inbound->id,
                    'body' => InboxEarringIncludedAutomationService::BODY_YES,
                    'sent_at' => now(),
                ]);

                return ['ok' => true, 'message' => $stored];
            });

        $this->app->instance(ChannelReplyService::class, $replies);

        $sent = app(InboxEarringIncludedAutomationService::class)->reply($conversation, $inbound);

        $this->assertNotNull($sent);
        $this->assertSame(InboxEarringIncludedAutomationService::BODY_YES, $sent->body);
        $this->assertTrue((bool) ($sent->raw_payload[InboxEarringIncludedAutomationService::RAW_FLAG] ?? false));
    }

    public function test_replies_yes_when_price_unit_is_set_from_priced_image_payload(): void
    {
        $product = $this->createProduct('সেট');
        $conversation = $this->createConversation();

        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_OUTBOUND,
            'body' => null,
            'raw_payload' => [
                InboxPriceQueryAutomationService::RAW_PRICED_PRODUCT_ID => $product->id,
            ],
            'sent_at' => now()->subMinute(),
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'earrings included?',
            'sent_at' => now(),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldReceive('sendText')
            ->once()
            ->andReturnUsing(function () use ($conversation, $inbound): array {
                $stored = ChannelMessage::query()->create([
                    'channel_conversation_id' => $conversation->id,
                    'direction' => ChannelMessage::DIRECTION_OUTBOUND,
                    'reply_to_message_id' => $inbound->id,
                    'body' => InboxEarringIncludedAutomationService::BODY_YES,
                    'sent_at' => now(),
                ]);

                return ['ok' => true, 'message' => $stored];
            });

        $this->app->instance(ChannelReplyService::class, $replies);

        $sent = app(InboxEarringIncludedAutomationService::class)->reply($conversation, $inbound);

        $this->assertNotNull($sent);
    }

    public function test_declines_earrings_when_price_unit_is_piece(): void
    {
        $product = $this->createProduct('পিস');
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
            'body' => 'কানের দুল সহ না কি',
            'sent_at' => now(),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldReceive('sendText')
            ->once()
            ->withArgs(function ($conv, $body, $human, $replyTo) use ($conversation, $inbound): bool {
                return $conv->id === $conversation->id
                    && $body === InboxEarringIncludedAutomationService::BODY_NO_PIECE
                    && $human === false
                    && $replyTo?->id === $inbound->id;
            })
            ->andReturnUsing(function () use ($conversation, $inbound): array {
                $stored = ChannelMessage::query()->create([
                    'channel_conversation_id' => $conversation->id,
                    'direction' => ChannelMessage::DIRECTION_OUTBOUND,
                    'reply_to_message_id' => $inbound->id,
                    'body' => InboxEarringIncludedAutomationService::BODY_NO_PIECE,
                    'sent_at' => now(),
                ]);

                return ['ok' => true, 'message' => $stored];
            });
        $this->app->instance(ChannelReplyService::class, $replies);

        $sent = app(InboxEarringIncludedAutomationService::class)->reply($conversation, $inbound);

        $this->assertNotNull($sent);
        $this->assertSame(InboxEarringIncludedAutomationService::BODY_NO_PIECE, $sent->body);
    }

    public function test_does_not_reply_when_price_unit_is_pair(): void
    {
        $product = $this->createProduct('জোড়া');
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
            'body' => 'কানের দুল সহ না কি',
            'sent_at' => now(),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldNotReceive('sendText');
        $this->app->instance(ChannelReplyService::class, $replies);

        $sent = app(InboxEarringIncludedAutomationService::class)->reply($conversation, $inbound);

        $this->assertNull($sent);
    }

    public function test_does_not_reply_for_non_necklace_product(): void
    {
        $category = Category::query()->create([
            'name' => 'Bangles',
            'slug' => 'bangles-'.uniqid(),
            'is_homepage' => true,
            'is_active' => true,
        ]);

        $bangle = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Silver Bangle',
            'slug' => 'silver-bangle-'.uniqid(),
            'price' => 500,
            'purchase_price' => 200,
            'price_unit' => 'পিস',
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        $conversation = $this->createConversation();

        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'matched_product_id' => $bangle->id,
            'sent_at' => now()->subMinute(),
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'কানের দুল সহ না কি',
            'sent_at' => now(),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldNotReceive('sendText');
        $this->app->instance(ChannelReplyService::class, $replies);

        $sent = app(InboxEarringIncludedAutomationService::class)->reply($conversation, $inbound);

        $this->assertNull($sent);
    }
}
