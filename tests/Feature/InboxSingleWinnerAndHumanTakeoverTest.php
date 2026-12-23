<?php

namespace Tests\Feature;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Services\Channels\InboxAutoReplyContextGate;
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
}
