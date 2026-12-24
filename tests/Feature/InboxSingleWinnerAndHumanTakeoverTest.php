<?php

namespace Tests\Feature;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Services\Channels\InboxAutoReplyContextGate;
use App\Services\Channels\MessengerInboundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class InboxSingleWinnerAndHumanTakeoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_winner_lock_allows_only_one_automation_per_inbound_message(): void
    {
        Cache::flush();

        $conversation = ChannelConversation::query()->create([
            'channel' => 'messenger',
            'external_user_id' => 'user-sw',
            'customer_name' => 'Test Customer',
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'দাম কত',
            'sent_at' => now(),
        ]);

        $gate = app(InboxAutoReplyContextGate::class);

        $first = $gate->approveOrHold($conversation, $inbound, 'Reply A', 'automation_a');
        $second = $gate->approveOrHold($conversation, $inbound, 'Reply B', 'automation_b');

        $this->assertTrue($first);
        $this->assertFalse($second);
    }

    public function test_human_takeover_pauses_auto_replies_for_15_minutes_on_that_conversation(): void
    {
        Cache::flush();

        $convA = ChannelConversation::query()->create([
            'channel' => 'messenger',
            'external_user_id' => 'user-ha',
            'customer_name' => 'Customer A',
        ]);

        $convB = ChannelConversation::query()->create([
            'channel' => 'messenger',
            'external_user_id' => 'user-hb',
            'customer_name' => 'Customer B',
        ]);

        $msgA = ChannelMessage::query()->create([
            'channel_conversation_id' => $convA->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'দাম কত',
            'sent_at' => now(),
        ]);

        $msgB = ChannelMessage::query()->create([
            'channel_conversation_id' => $convB->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'দাম কত',
            'sent_at' => now(),
        ]);

        InboxAutoReplyContextGate::markHumanReplied($convA->id);

        $gate = app(InboxAutoReplyContextGate::class);

        $this->assertFalse($gate->approveOrHold($convA, $msgA, 'Auto reply', 'order_process'));
        $this->assertTrue($gate->approveOrHold($convB, $msgB, 'Auto reply', 'order_process'));
    }

    public function test_meta_ads_echo_marks_latest_inbound_replied_without_pausing_next_query(): void
    {
        Cache::flush();

        $conversation = ChannelConversation::query()->create([
            'channel' => 'messenger',
            'external_user_id' => 'customer-meta-ad',
            'customer_name' => 'Meta Ad Customer',
        ]);

        $firstInbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'দাম কত',
            'sent_at' => now()->subSeconds(5),
        ]);

        $inboundService = app(MessengerInboundService::class);

        $inboundService->handleWebhookPayload([
            'object' => 'page',
            'entry' => [
                [
                    'id' => 'page-123',
                    'messaging' => [
                        [
                            'sender' => ['id' => 'page-123'],
                            'recipient' => ['id' => 'customer-meta-ad'],
                            'timestamp' => now()->getTimestampMs(),
                            'message' => [
                                'is_echo' => true,
                                'mid' => 'mid.meta.ad.template.1',
                                'text' => 'Hi! Please let us know how we can help you.',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $gate = app(InboxAutoReplyContextGate::class);

        // First inbound is already treated as replied by the Meta Ads template echo.
        $this->assertFalse($gate->approveOrHold($conversation, $firstInbound, 'Auto reply', 'order_process'));
        // Conversation is NOT paused for 15 minutes; the next unreplied query still gets automated.
        $this->assertFalse(InboxAutoReplyContextGate::isHumanActive((int) $conversation->id));

        $nextInbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'দাম কত',
            'sent_at' => now(),
        ]);

        $this->assertTrue($gate->approveOrHold($conversation, $nextInbound, 'Auto reply', 'order_process'));
    }
}
