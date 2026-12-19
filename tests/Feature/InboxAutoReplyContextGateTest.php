<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminInboxAutomations;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\User;
use App\Services\Admin\GeminiClient;
use App\Services\Channels\ChannelReplyService;
use App\Services\Channels\InboxAutomationSettings;
use App\Services\Channels\InboxAutoReplyContextGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InboxAutoReplyContextGateTest extends TestCase
{
    use RefreshDatabase;

    private function createConversation(): ChannelConversation
    {
        return ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-gate-'.uniqid(),
            'customer_name' => 'Gate Customer',
            'last_inbound_at' => now(),
        ]);
    }

    public function test_gate_1_short_unambiguous_message_passes_without_calling_gemini(): void
    {
        app(InboxAutomationSettings::class)->save([
            InboxAutomationSettings::GEMINI_CROSSCHECK => true,
        ]);

        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldNotReceive('generateJson');
        $this->app->instance(GeminiClient::class, $gemini);

        $conversation = $this->createConversation();
        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'দাম ফিক্সড?',
            'sent_at' => now(),
        ]);

        $approved = app(InboxAutoReplyContextGate::class)
            ->approveOrHold($conversation, $inbound, 'জি আপু, আমাদের প্রোডাক্টের দাম ফিক্সড।', 'price_negotiate');

        $this->assertTrue($approved);
    }

    public function test_gate_2_and_3_gemini_rejects_and_sends_polite_hold_message_once(): void
    {
        app(InboxAutomationSettings::class)->save([
            InboxAutomationSettings::GEMINI_CROSSCHECK => true,
        ]);

        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldReceive('isConfigured')->andReturn(true);
        $gemini->shouldReceive('generateJson')
            ->twice()
            ->andReturn([
                'appropriate' => false,
                'needs_manual_check' => true,
            ]);
        $this->app->instance(GeminiClient::class, $gemini);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldReceive('sendText')
            ->once()
            ->withArgs(function ($conv, $body): bool {
                return $body === InboxAutoReplyContextGate::HOLD_MESSAGE;
            })
            ->andReturnUsing(function ($conv, $body, $force, $replyTo): array {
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

        $conversation = $this->createConversation();
        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'আমি অনুষ্ঠানে ব্যস্ত ছিলাম। আপনার পার্সেল না আসার আগে অন্য জায়গা থেকে কিনে ফেলেছি।',
            'sent_at' => now(),
        ]);

        $gate = app(InboxAutoReplyContextGate::class);

        // First rejection sends hold message once
        $this->assertFalse($gate->approveOrHold($conversation, $inbound, 'ডেলিভারি চার্জ ১২০ টাকা।', 'advance'));
        // Second rejection within 60 minutes skips hold message (cooldown)
        $this->assertFalse($gate->approveOrHold($conversation, $inbound, 'ডেলিভারি চার্জ ১২০ টাকা।', 'delivery_charge'));

        $stats = InboxAutoReplyContextGate::stats();
        $this->assertNotNull($stats['last_run_at']);
        $this->assertSame(2, $stats['rejected']);
        $this->assertSame(1, $stats['held']);
    }

    public function test_admin_can_toggle_gemini_crosscheck_in_inbox_automations(): void
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Livewire::actingAs($admin)
            ->test(AdminInboxAutomations::class)
            ->assertSet('geminiCrosscheck', false)
            ->assertSee('Gemini Context Cross-Check (3-Gate Guard)')
            ->call('toggleGeminiCrosscheck')
            ->assertSet('geminiCrosscheck', true);

        $this->assertTrue(app(InboxAutomationSettings::class)->enabled(InboxAutomationSettings::GEMINI_CROSSCHECK));
    }
}
