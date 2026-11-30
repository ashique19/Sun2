<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminInbox;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminInboxZoomAndCopyTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');

        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function conversation(): ChannelConversation
    {
        return ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'psid-zoom-test',
            'customer_name' => 'Farhana',
            'last_inbound_at' => now(),
        ]);
    }

    #[Test]
    public function inbox_renders_image_zoom_modal_and_zoom_triggers_on_photos(): void
    {
        $admin = $this->adminUser();
        $conversation = $this->conversation();

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'external_message_id' => 'm_inbound_photo',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => null,
            'media_url' => 'https://example.test/inbound.jpg',
            'media_mime' => 'image/jpeg',
            'sent_at' => now()->subMinutes(5),
        ]);

        $outbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'external_message_id' => 'm_outbound_photo',
            'direction' => ChannelMessage::DIRECTION_OUTBOUND,
            'body' => 'Here is the jewelry photo',
            'media_url' => 'https://example.test/outbound.jpg',
            'media_mime' => 'image/jpeg',
            'sent_at' => now()->subMinute(),
        ]);

        Livewire::actingAs($admin)
            ->withQueryParams(['conversation' => $conversation->id])
            ->test(AdminInbox::class)
            ->assertSeeHtml('data-inbox-zoom-url="'.$inbound->staffMediaUrl().'"')
            ->assertSeeHtml('data-inbox-zoom-url="'.$outbound->staffMediaUrl().'"')
            ->assertSeeHtml('inbox-zoom-image')
            ->assertSeeHtml('title="Zoom photo"');

        $this->actingAs($admin)
            ->get(route('admin.inbox', ['conversation' => $conversation->id]))
            ->assertOk()
            ->assertSee('Photo zoom viewer', false)
            ->assertSee('data-inbox-image-zoom-modal', false);
    }

    #[Test]
    public function message_bubble_context_menu_includes_copy_action(): void
    {
        $admin = $this->adminUser();
        $conversation = $this->conversation();

        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'external_message_id' => 'm_customer_text',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'আমার ঠিকানা ধানমন্ডি ৮এ, ফোন ০১৭০০০০০০০০',
            'sent_at' => now()->subMinutes(2),
        ]);

        Livewire::actingAs($admin)
            ->withQueryParams(['conversation' => $conversation->id])
            ->test(AdminInbox::class)
            ->assertSeeHtml('copyText()')
            ->assertSeeHtml('Copy selected text')
            ->assertSeeHtml('data-inbox-map-menu');
    }
}
