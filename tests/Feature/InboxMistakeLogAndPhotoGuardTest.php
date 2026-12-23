<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminInbox;
use App\Livewire\Admin\AdminInboxAutomations;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Models\User;
use App\Services\Channels\InboxAutoReplyMistakeLog;
use App\Services\Channels\InboxStockAvailabilityAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InboxMistakeLogAndPhotoGuardTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_admin_can_flag_wrong_auto_reply_and_view_or_dismiss_on_automations_page(): void
    {
        $admin = $this->adminUser();

        $conversation = ChannelConversation::query()->create([
            'channel' => 'messenger',
            'external_user_id' => 'user-mistake-1',
            'customer_name' => 'Rina Akter',
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'দোনোটা মিলে কত?',
            'sent_at' => now()->subMinute(),
        ]);

        $outbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_OUTBOUND,
            'reply_to_message_id' => $inbound->id,
            'body' => 'উপরে ছবিতে দাম লিখে দিয়েছি, চেক করবেন প্লিজ।',
            'raw_payload' => ['auto_priced_reminder' => true],
            'sent_at' => now(),
        ]);

        $this->assertTrue(InboxAutoReplyMistakeLog::isAutoReply($outbound));

        Livewire::actingAs($admin)
            ->test(AdminInbox::class)
            ->set('selectedConversationId', $conversation->id)
            ->call('flagAutoReplyMistake', $outbound->id)
            ->assertSet('statusMessage', 'Auto-reply flagged to Mistakes Log.');

        $entries = InboxAutoReplyMistakeLog::all();
        $this->assertCount(1, $entries);
        $this->assertSame('priced_reminder', $entries[0]['automation']);
        $this->assertSame('দোনোটা মিলে কত?', $entries[0]['customer_message']);

        Livewire::actingAs($admin)
            ->test(AdminInboxAutomations::class)
            ->assertSee('Flagged Auto-Reply Mistakes (1)')
            ->assertSee('Rina Akter')
            ->assertSee('দোনোটা মিলে কত?')
            ->call('dismissMistake', $outbound->id)
            ->assertDontSee('Flagged Auto-Reply Mistakes (1)');
    }

    public function test_stock_availability_ignores_matched_product_photo_older_than_30_minutes(): void
    {
        $product = Product::query()->create([
            'name' => 'Old Matched Ring',
            'slug' => 'old-matched-ring',
            'price' => 250,
            'stock_quantity' => 0,
            'is_published' => true,
        ]);

        $conversation = ChannelConversation::query()->create([
            'channel' => 'messenger',
            'external_user_id' => 'user-stale-photo',
            'customer_name' => 'Stale Photo User',
        ]);

        // Matched photo sent 2 hours ago (outside 30-minute window)
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'matched_product_id' => $product->id,
            'sent_at' => now()->subHours(2),
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'এটা কি আছে?',
            'sent_at' => now(),
        ]);

        $service = app(InboxStockAvailabilityAutomationService::class);
        $this->assertFalse($service->isMatchedProductOutOfStock($conversation, $inbound));
    }
}
