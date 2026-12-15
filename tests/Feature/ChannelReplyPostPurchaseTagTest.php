<?php

namespace Tests\Feature;

use App\Models\ChannelConversation;
use App\Services\Channels\ChannelReplyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChannelReplyPostPurchaseTagTest extends TestCase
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

    public function test_outside_24h_blocked_without_force_and_uses_post_purchase_tag_with_force(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'message_id' => 'm_tag_1',
                'recipient_id' => 'psid-old',
            ], 200),
        ]);

        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-old',
            'customer_name' => 'Test Customer',
            'last_inbound_at' => now()->subHours(30),
        ]);

        $blocked = app(ChannelReplyService::class)->sendText($conversation, 'ডেলিভারি ম্যান ফোনে পাচ্ছে না');
        $this->assertFalse($blocked['ok']);
        $this->assertTrue($blocked['outside_window']);

        $sent = app(ChannelReplyService::class)->sendText($conversation, 'ডেলিভারি ম্যান ফোনে পাচ্ছে না', true);
        $this->assertTrue($sent['ok']);

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return str_contains($request->url(), '/me/messages')
                && ($data['messaging_type'] ?? null) === 'MESSAGE_TAG'
                && ($data['tag'] ?? null) === 'POST_PURCHASE_UPDATE';
        });
    }

    public function test_within_24h_uses_standard_response_messaging_type(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'message_id' => 'm_resp_1',
                'recipient_id' => 'psid-fresh',
            ], 200),
        ]);

        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-fresh',
            'customer_name' => 'Fresh Customer',
            'last_inbound_at' => now()->subHour(),
        ]);

        $sent = app(ChannelReplyService::class)->sendText($conversation, 'Hello');
        $this->assertTrue($sent['ok']);

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return str_contains($request->url(), '/me/messages')
                && ($data['messaging_type'] ?? null) === 'RESPONSE'
                && ! array_key_exists('tag', $data);
        });
    }
}
