<?php

namespace Tests\Feature;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Services\Channels\InboxQuickReplyMatcher;
use App\Services\Channels\InboxThanksAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InboxThanksAutomationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function thank_you_messages_trigger_welcome_reply_and_questions_or_declines_do_not(): void
    {
        config([
            'facebook.messenger.enabled' => true,
            'facebook.messenger.app_secret' => '',
            'facebook.messenger.page_access_token' => 'test-token',
            'facebook.graph_version' => 'v25.0',
        ]);

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['message_id' => 'm_welcome_1'], 200),
        ]);

        $matcher = app(InboxQuickReplyMatcher::class);

        foreach (['Thank you', 'Thanks apu', 'tnx', 'dhonnobad', 'ধন্যবাদ আপু', 'অনেক ধন্যবাদ'] as $phrase) {
            $this->assertTrue($matcher->looksLikeThanks($phrase), "Expected thanks match for: {$phrase}");
        }

        foreach ([
            'No thanks',
            'Thanks, koto taka?',
            'ধন্যবাদ, ডেলিভারি চার্জ কত?',
            'Thanks, parcel paichi',
            'Amr akta program ache ty',
            'Emergency ty jodi 13 tarikhe dile aktu valo hoy',
        ] as $nonThanks) {
            $this->assertFalse($matcher->looksLikeThanks($nonThanks), "Expected non-thanks for: {$nonThanks}");
        }

        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-7286',
            'customer_name' => 'Customer',
            'last_inbound_at' => now(),
        ]);

        $message = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'Thank you apu',
            'sent_at' => now(),
        ]);

        $reply = app(InboxThanksAutomationService::class)->reply($conversation, $message);

        $this->assertNotNull($reply);
        $this->assertSame(InboxThanksAutomationService::BODY, $reply->body);
        $this->assertTrue((bool) ($reply->raw_payload[InboxThanksAutomationService::RAW_FLAG] ?? false));
    }
}
