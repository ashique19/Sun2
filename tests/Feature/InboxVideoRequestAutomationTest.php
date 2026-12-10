<?php

namespace Tests\Feature;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Channels\InboxVideoRequestAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InboxVideoRequestAutomationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function sends_product_video_url_when_available_and_politely_declines_when_missing(): void
    {
        config([
            'facebook.messenger.enabled' => true,
            'facebook.messenger.app_secret' => '',
            'facebook.messenger.page_access_token' => 'test-token',
            'facebook.graph_version' => 'v25.0',
        ]);

        Http::fake([
            'https://graph.facebook.com/*' => Http::sequence()
                ->push(['message_id' => 'm_vid_1'], 200)
                ->push(['message_id' => 'm_vid_2'], 200),
        ]);

        $withVideo = Product::query()->create([
            'name' => 'Silver Bangles',
            'slug' => 'silver-bangles-vid',
            'sku' => 'SB-V1',
            'price' => 350,
            'video_url' => 'https://www.facebook.com/reel/555666777',
            'is_published' => true,
            'display_order' => 1,
        ]);

        $withoutVideo = Product::query()->create([
            'name' => 'Gold Ring',
            'slug' => 'gold-ring-novid',
            'sku' => 'GR-NV1',
            'price' => 250,
            'video_url' => null,
            'is_published' => true,
            'display_order' => 2,
        ]);

        // Case 1: Video is available
        $conv1 = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-vid-1',
            'customer_name' => 'Customer 1',
            'last_inbound_at' => now(),
        ]);

        ChannelMessage::query()->create([
            'channel_conversation_id' => $conv1->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'matched_product_id' => $withVideo->id,
            'sent_at' => now()->subMinute(),
        ]);

        $ask1 = ChannelMessage::query()->create([
            'channel_conversation_id' => $conv1->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'Apu real video ache?',
            'sent_at' => now(),
        ]);

        $reply1 = app(InboxVideoRequestAutomationService::class)->reply($conv1, $ask1);
        $this->assertNotNull($reply1);
        $this->assertStringContainsString('https://www.facebook.com/reel/555666777', (string) $reply1->body);

        // Case 2: No video available
        $conv2 = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-vid-2',
            'customer_name' => 'Customer 2',
            'last_inbound_at' => now(),
        ]);

        ChannelMessage::query()->create([
            'channel_conversation_id' => $conv2->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'matched_product_id' => $withoutVideo->id,
            'sent_at' => now()->subMinute(),
        ]);

        $ask2 = ChannelMessage::query()->create([
            'channel_conversation_id' => $conv2->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'ভিডিও দেখান প্লিজ',
            'sent_at' => now(),
        ]);

        $reply2 = app(InboxVideoRequestAutomationService::class)->reply($conv2, $ask2);
        $this->assertNotNull($reply2);
        $this->assertSame(InboxVideoRequestAutomationService::BODY_NO_VIDEO, $reply2->body);
    }
}
