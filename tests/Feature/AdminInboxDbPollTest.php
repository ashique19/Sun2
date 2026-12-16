<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminInbox;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminInboxDbPollTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');

        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_db_poll_picks_up_webhook_delivered_message_immediately(): void
    {
        config()->set('channels.inbox.realtime_enabled', false);
        config()->set('channels.inbox.db_poll_seconds', 2);

        $admin = $this->adminUser();

        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-db-poll-1',
            'customer_name' => 'Poll Customer',
            'last_inbound_at' => now()->subMinutes(5),
        ]);

        $initial = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => 'in',
            'body' => 'Initial hello',
            'sent_at' => now()->subMinutes(5),
        ]);

        $component = Livewire::actingAs($admin)
            ->test(AdminInbox::class, ['thread' => $conversation->id])
            ->assertSet('lastSeenMessageId', $initial->id)
            ->assertSeeHtml('data-db-poll-seconds="2"')
            ->assertSee('Initial hello');

        // Poll with no new DB message — stays at initial ID
        $component->call('pollDbUpdates')
            ->assertSet('lastSeenMessageId', $initial->id);

        // Simulate webhook saving a new inbound message directly to DB
        $incoming = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => 'in',
            'body' => 'Fresh webhook message',
            'sent_at' => now(),
        ]);
        $conversation->update(['last_inbound_at' => now()]);

        // Next DB poll sees the new message and renders it immediately
        $component->call('pollDbUpdates')
            ->assertSet('lastSeenMessageId', $incoming->id)
            ->assertSee('Fresh webhook message');
    }

    public function test_db_poll_is_disabled_when_realtime_echo_is_enabled(): void
    {
        config()->set('channels.inbox.realtime_enabled', true);

        $admin = $this->adminUser();

        Livewire::actingAs($admin)
            ->test(AdminInbox::class)
            ->assertDontSeeHtml('data-db-poll-seconds=');
    }
}
