<?php

namespace Tests\Unit;

use App\Models\ChannelConversation;
use App\Models\Order;
use App\Services\Channels\ChannelReplyService;
use App\Services\Channels\CourierHoldFollowUpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CourierHoldFollowUpServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function sends_once_per_order_when_conversation_is_within_messenger_window(): void
    {
        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-hold-1',
            'customer_name' => 'Test Apu',
            'last_inbound_at' => now()->subHours(2),
        ]);

        $order = Order::query()->create([
            'order_number' => '27900',
            'name' => 'Test Apu',
            'phone' => '01755555555',
            'address' => 'Dhaka',
            'status' => 'dispatched',
            'subtotal' => 800,
            'total' => 800,
            'channel_conversation_id' => $conversation->id,
            'placed_at' => now()->subDay(),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldReceive('sendText')
            ->once()
            ->withArgs(fn (ChannelConversation $c, string $text): bool => $c->id === $conversation->id && str_contains($text, '#27900'))
            ->andReturn(['ok' => true, 'message' => null, 'error' => null, 'outside_window' => false]);

        $service = new CourierHoldFollowUpService($replies);

        $this->assertTrue($service->notifyIfEligible($order));
        // Second hold webhook for the same order must not spam the customer.
        $this->assertFalse($service->notifyIfEligible($order));
    }

    #[Test]
    public function skips_when_conversation_is_outside_24h_window(): void
    {
        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-hold-2',
            'customer_name' => 'Old Apu',
            'last_inbound_at' => now()->subHours(30),
        ]);

        $order = Order::query()->create([
            'order_number' => '27901',
            'name' => 'Old Apu',
            'phone' => '01766666666',
            'address' => 'Dhaka',
            'status' => 'dispatched',
            'subtotal' => 800,
            'total' => 800,
            'channel_conversation_id' => $conversation->id,
            'placed_at' => now()->subDays(2),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldNotReceive('sendText');

        $service = new CourierHoldFollowUpService($replies);

        $this->assertFalse($service->notifyIfEligible($order));
    }
}
