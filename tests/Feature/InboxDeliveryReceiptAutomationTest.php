<?php

namespace Tests\Feature;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Services\Channels\InboxDeliveryReceiptAutomationService;
use App\Services\Channels\InboxQuickReplyMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InboxDeliveryReceiptAutomationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function delivery_receipt_is_not_treated_as_delivery_charge_and_triggers_thanks_reply(): void
    {
        config([
            'facebook.messenger.enabled' => true,
            'facebook.messenger.app_secret' => '',
            'facebook.messenger.page_access_token' => 'test-token',
            'facebook.graph_version' => 'v25.0',
        ]);

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['message_id' => 'm_thanks_1'], 200),
        ]);

        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-7080',
            'customer_name' => 'Projapoti Sathi',
            'last_inbound_at' => now(),
        ]);

        $message = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'ডেলিভারি পেয়েছি',
            'sent_at' => now(),
        ]);

        $matcher = app(InboxQuickReplyMatcher::class);
        $this->assertFalse($matcher->isDeliveryChargeAsk($message));
        $this->assertTrue($matcher->looksLikeDeliveryReceipt('ডেলিভারি পেয়েছি'));
        $this->assertTrue($matcher->looksLikeDeliveryReceipt('parcel paichi apu'));
        $this->assertTrue($matcher->looksLikeDeliveryReceipt('হাতে পেয়েছি'));
        $this->assertTrue($matcher->looksLikeDeliveryReceipt('প্রোডাক্ট ভালো আসছে'));
        $this->assertTrue($matcher->looksLikeDeliveryReceipt('প্রডাক্ট ভালো আসছে'));
        $this->assertFalse($matcher->looksLikePriceQuery('প্রোডাক্ট ভালো আসছে'));
        $this->assertFalse($matcher->looksLikeDeliveryReceipt('ডেলিভারি পাইনি'));
        $this->assertFalse($matcher->looksLikeDeliveryReceipt('parcel pai ni'));

        $reply = app(InboxDeliveryReceiptAutomationService::class)->reply($conversation, $message);

        $this->assertNotNull($reply);
        $this->assertSame(InboxDeliveryReceiptAutomationService::BODY, $reply->body);
        $this->assertTrue((bool) ($reply->raw_payload[InboxDeliveryReceiptAutomationService::RAW_FLAG] ?? false));
    }
}
