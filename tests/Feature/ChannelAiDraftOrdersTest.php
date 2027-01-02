<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminOrders;
use App\Livewire\Admin\AdminOrderShow;
use App\Models\Area;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\City;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\Admin\GeminiClient;
use App\Services\Admin\ProductImageHashService;
use App\Services\Channels\ChannelConversationService;
use App\Services\Channels\ChannelOrderDraftService;
use App\Services\Channels\ChannelReplyService;
use App\Support\AdminOrderSegment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\ProductPhotoFixtures;
use Tests\TestCase;

class ChannelAiDraftOrdersTest extends TestCase
{
    use ProductPhotoFixtures;
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function moderatorUser(): User
    {
        Role::findOrCreate('moderator');
        $user = User::factory()->create();
        $user->assignRole('moderator');

        return $user;
    }

    private function product(array $overrides = []): Product
    {
        return Product::query()->create(array_merge([
            'name' => 'Silk Kurti',
            'slug' => 'silk-kurti-'.uniqid(),
            'sku' => 'SK'.random_int(100, 999),
            'price' => 1200,
            'purchase_price' => 500,
            'stock_quantity' => 25,
            'is_published' => true,
            'display_order' => 0,
        ], $overrides));
    }

    private function baseOrder(array $overrides = []): Order
    {
        return Order::query()->create(array_merge([
            'order_number' => (string) random_int(10000, 99999),
            'name' => 'Customer',
            'phone' => '01627237432',
            'address' => 'House 1',
            'city' => 'Dhaka',
            'subtotal' => 1200,
            'delivery_charge' => 80,
            'discount' => 0,
            'total' => 1280,
            'cod_amount' => 1280,
            'due_amount' => 1280,
            'payment_status' => 'unpaid',
            'payment_method' => 'cod',
            'status' => 'new',
            'placed_at' => now(),
            'placed_via' => Order::PLACED_VIA_STOREFRONT,
        ], $overrides));
    }

    public function test_draft_ai_segment_lists_only_drafts_and_excludes_from_all(): void
    {
        $this->baseOrder(['status' => 'new', 'order_number' => '1001']);
        $draft = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '1002',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
        ]);
        $this->baseOrder(['status' => 'dispatched', 'order_number' => '1003']);

        $this->assertSame(1, AdminOrderSegment::count('draft-ai'));
        $this->assertSame(1, AdminOrderSegment::count('new'));
        $this->assertSame(2, AdminOrderSegment::count('all'));
        $this->assertTrue(
            AdminOrderSegment::apply(Order::query(), 'draft-ai')->whereKey($draft->id)->exists()
        );
        $this->assertFalse(
            AdminOrderSegment::apply(Order::query(), 'all')->whereKey($draft->id)->exists()
        );
    }

    public function test_staff_can_open_draft_ai_segment_but_moderator_cannot(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin)
            ->get(route('admin.orders.draft-ai'))
            ->assertOk();

        $moderator = $this->moderatorUser();
        $this->actingAs($moderator)
            ->get(route('admin.orders.draft-ai'))
            ->assertForbidden();
    }

    public function test_moderator_cannot_view_draft_order_show(): void
    {
        $draft = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '2001',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
        ]);

        $this->actingAs($this->moderatorUser())
            ->get(route('admin.orders.show', $draft))
            ->assertForbidden();

        $this->actingAs($this->adminUser())
            ->get(route('admin.orders.show', $draft))
            ->assertOk();
    }

    public function test_messenger_webhook_stores_message_without_auto_creating_ai_draft(): void
    {
        config([
            'facebook.messenger.enabled' => true,
            'facebook.messenger.app_secret' => '',
            'gemini.api_key' => null,
        ]);

        $product = $this->product(['name' => 'Silk Kurti']);

        $body = json_encode([
            'object' => 'page',
            'entry' => [[
                'id' => 'PAGE123',
                'time' => time(),
                'messaging' => [[
                    'sender' => ['id' => 'PSID999'],
                    'recipient' => ['id' => 'PAGE123'],
                    'timestamp' => (int) (microtime(true) * 1000),
                    'message' => [
                        'mid' => 'm_test_1',
                        'text' => "Rahim\n01627237432\nHouse 12, Dhanmondi, Dhaka\nSilk Kurti",
                    ],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR);

        $this->call(
            'POST',
            '/api/webhooks/messenger',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            $body,
        )->assertOk()->assertSee('EVENT_RECEIVED', false);

        $conversation = ChannelConversation::query()
            ->where('channel', ChannelConversation::CHANNEL_MESSENGER)
            ->where('external_user_id', 'PSID999')
            ->first();

        $this->assertNotNull($conversation);
        $this->assertSame(1, $conversation->messages()->count());
        $this->assertNull($conversation->draft_order_id);
        $this->assertSame(0, Order::query()->where('status', Order::STATUS_DRAFT)->count());

        // Duplicate mid is idempotent — still one message, still no draft.
        $this->call(
            'POST',
            '/api/webhooks/messenger',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            $body,
        )->assertOk();

        $this->assertSame(1, ChannelMessage::query()->count());
        $this->assertSame(0, Order::query()->where('status', Order::STATUS_DRAFT)->count());
        $this->assertSame(25, $product->fresh()->stock_quantity);
    }

    public function test_confirm_draft_moves_to_new_reserves_stock_and_clears_draft_pointer(): void
    {
        $product = $this->product(['stock_quantity' => 10]);
        $admin = $this->adminUser();

        $city = City::query()->firstOrCreate(
            ['name' => 'Dhaka'],
            [
                'division' => null,
                'is_dhaka' => true,
                'is_active' => true,
                'slug' => 'dhaka-'.uniqid(),
            ],
        );

        // `syncDraftFromConversation()` resolves parsed city/area text via DB rows.
        Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Mirpur'],
            [
                'police_station' => null,
                'is_active' => true,
                'unit_type' => 'thana',
                'slug' => 'mirpur-'.uniqid(),
                'delivery_charge_upto_5' => 80,
                'delivery_charge_over_5' => 150,
            ],
        );

        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_CONFIRM',
            'last_inbound_at' => now(),
        ]);

        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'external_message_id' => 'm_confirm',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => "Nila\n01627237432\nMirpur, Dhaka\n{$product->name}",
            'sent_at' => now(),
        ]);

        config(['gemini.api_key' => null]);

        $draft = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertNotNull($draft);
        $this->assertTrue($draft->isAiDraft());
        $this->assertSame(10, $product->fresh()->stock_quantity);

        $confirmed = app(ChannelOrderDraftService::class)->confirm($draft, $admin->id);

        $this->assertSame('new', $confirmed->status);
        $this->assertSame(9, $product->fresh()->stock_quantity);
        $this->assertNull($conversation->fresh()->draft_order_id);
        $this->assertSame($conversation->id, $confirmed->channel_conversation_id);
        $this->assertTrue(
            AdminOrderSegment::apply(Order::query(), 'new')->whereKey($confirmed->id)->exists()
        );
        $this->assertFalse(
            AdminOrderSegment::apply(Order::query(), 'draft-ai')->whereKey($confirmed->id)->exists()
        );

        // Orders created/confirmed from Inbox threads should keep a trace to the conversation.
        Livewire::actingAs($admin)
            ->test(AdminOrderShow::class, ['order' => $confirmed])
            ->assertSeeHtml('aria-label="Open conversation in Inbox"');
    }

    public function test_staff_entered_city_and_area_are_preserved_on_weak_resync_when_parser_outputs_null(): void
    {
        $product = $this->product(['stock_quantity' => 10]);
        $admin = $this->adminUser();

        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_PRESERVE',
            'last_inbound_at' => now(),
        ]);

        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'external_message_id' => 'm_preserve_1',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => "Nila\n01627237432\n{$product->name}",
            'sent_at' => now(),
        ]);

        config(['gemini.api_key' => null]);

        $draft = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertNotNull($draft);
        $this->assertTrue($draft->isAiDraft());
        $this->assertTrue(blank($draft->city));
        $this->assertTrue(blank($draft->area));

        // Staff fixes location on the draft UI.
        $draft->forceFill([
            'city' => 'Dhaka',
            'area' => 'Mirpur',
        ])->save();

        // Another message comes in, but still without city/area text.
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'external_message_id' => 'm_preserve_2',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => "Nila\n01627237432\n{$product->name}",
            'sent_at' => now(),
        ]);

        $resynced = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertSame($draft->id, $resynced->id);
        $this->assertSame('Dhaka', $resynced->city);
        $this->assertSame('Mirpur', $resynced->area);
    }

    public function test_livewire_confirm_draft_from_list(): void
    {
        $admin = $this->adminUser();
        $product = $this->product(['stock_quantity' => 5]);

        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_LW',
            'last_inbound_at' => now(),
        ]);

        $draft = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '3001',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
            'channel_conversation_id' => $conversation->id,
            'area' => 'Mirpur',
            'subtotal' => 1200,
            'total' => 1200,
            'cod_amount' => 1200,
            'due_amount' => 1200,
        ]);
        $draft->items()->create([
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 1200,
            'purchase_price' => 500,
            'base_price' => 1200,
            'line_total' => 1200,
            'commission_rate' => 0,
            'commission_earned' => 0,
        ]);
        $conversation->update(['draft_order_id' => $draft->id]);

        Livewire::actingAs($admin)
            ->test(AdminOrders::class, ['segment' => 'draft-ai'])
            ->call('confirmDraft', $draft->id)
            ->assertHasNoErrors();

        $this->assertSame('new', $draft->fresh()->status);
        $this->assertSame(4, $product->fresh()->stock_quantity);
    }

    public function test_confirm_draft_removes_inbox_staff_admin_note(): void
    {
        $admin = $this->adminUser();
        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_NOTE',
            'last_inbound_at' => now(),
            'customer_name' => 'Nila',
            'customer_phone' => '01627237432',
        ]);

        $draft = app(ChannelOrderDraftService::class)->ensureDraftForConversation($conversation, $admin->id);

        $draft->forceFill([
            'city' => 'Dhaka',
            'area' => 'Mirpur',
        ])->save();

        $this->assertSame(ChannelOrderDraftService::INBOX_STAFF_DRAFT_NOTE, $draft->admin_note);

        Livewire::actingAs($admin)
            ->test(AdminOrders::class, ['segment' => 'draft-ai'])
            ->call('confirmDraft', $draft->id)
            ->assertHasNoErrors();

        $confirmed = $draft->fresh();
        $this->assertSame('new', $confirmed->status);
        $this->assertNull($confirmed->admin_note);
    }

    public function test_confirm_draft_keeps_other_admin_note_text(): void
    {
        $admin = $this->adminUser();
        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_NOTE_KEEP',
            'last_inbound_at' => now(),
        ]);

        $draft = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '3002',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
            'channel_conversation_id' => $conversation->id,
            'area' => 'Mirpur',
            'admin_note' => ChannelOrderDraftService::INBOX_STAFF_DRAFT_NOTE.' Gift wrap requested.',
        ]);
        $conversation->update(['draft_order_id' => $draft->id]);

        $confirmed = app(ChannelOrderDraftService::class)->confirm($draft, $admin->id);

        $this->assertSame('new', $confirmed->status);
        $this->assertSame('Gift wrap requested.', $confirmed->admin_note);
    }

    public function test_confirm_draft_removes_ai_weak_admin_note(): void
    {
        $admin = $this->adminUser();
        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_WEAK_NOTE',
            'last_inbound_at' => now(),
        ]);

        $draft = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '3003',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
            'channel_conversation_id' => $conversation->id,
            'area' => 'Mirpur',
            'admin_note' => 'Draft by AI (Messenger). Weak: name_heuristic, chatty_transcript_discarded, address_unresolved_location',
        ]);
        $conversation->update(['draft_order_id' => $draft->id]);

        $confirmed = app(ChannelOrderDraftService::class)->confirm($draft, $admin->id);

        $this->assertSame('new', $confirmed->status);
        $this->assertNull($confirmed->admin_note);
    }

    public function test_confirm_draft_keeps_staff_text_after_ai_weak_note(): void
    {
        $admin = $this->adminUser();
        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_WEAK_KEEP',
            'last_inbound_at' => now(),
        ]);

        $draft = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '3004',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
            'channel_conversation_id' => $conversation->id,
            'area' => 'Mirpur',
            'admin_note' => 'Draft by AI (Messenger). Missing: area. Weak: name_heuristic, address_unresolved_location. Gift wrap requested.',
        ]);
        $conversation->update(['draft_order_id' => $draft->id]);

        $confirmed = app(ChannelOrderDraftService::class)->confirm($draft, $admin->id);

        $this->assertSame('new', $confirmed->status);
        $this->assertSame('Gift wrap requested.', $confirmed->admin_note);
    }

    public function test_conversation_viewer_and_reply_within_window(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['message_id' => 'm_out_1'], 200),
        ]);

        config([
            'facebook.messenger.page_access_token' => 'page-token',
            'facebook.graph_version' => 'v25.0',
        ]);

        $admin = $this->adminUser();
        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_REPLY',
            'last_inbound_at' => now()->subHour(),
        ]);
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'Hello',
            'sent_at' => now()->subHour(),
        ]);

        $draft = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '4001',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
            'channel_conversation_id' => $conversation->id,
        ]);
        $conversation->update(['draft_order_id' => $draft->id]);

        Livewire::actingAs($admin)
            ->test(AdminOrderShow::class, ['order' => $draft])
            ->assertSeeHtml('aria-label="Open conversation in Inbox"')
            ->call('toggleConversation')
            ->assertSet('showConversation', true)
            ->set('replyText', 'Thanks, confirming your order.')
            ->call('sendConversationReply')
            ->assertHasNoErrors()
            ->assertSet('message', 'Reply sent.');

        $this->assertSame(2, $conversation->messages()->count());
        $this->assertTrue(
            $conversation->messages()->where('direction', ChannelMessage::DIRECTION_OUTBOUND)->exists()
        );
        Http::assertSent(fn ($request) => str_contains($request->url(), '/me/messages'));
    }

    public function test_reply_blocked_outside_24h_window(): void
    {
        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_OLD',
            'last_inbound_at' => now()->subHours(25),
        ]);

        $result = app(ChannelReplyService::class)->sendText($conversation, 'Too late');

        $this->assertFalse($result['ok']);
        $this->assertTrue($result['outside_window']);
        $this->assertSame(0, $conversation->messages()->count());
    }

    public function test_gemini_parse_path_used_when_configured(): void
    {
        $product = $this->product(['name' => 'Photo Kurti']);

        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldReceive('isConfigured')->andReturn(true);
        $gemini->shouldReceive('generateJsonFromParts')->once()->andReturn([
            'name' => 'Sajida',
            'phone' => '01712345678',
            'address' => 'Road 4, Gulshan',
            'city' => 'Dhaka',
            'area' => 'Gulshan',
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
        ]);
        $this->app->instance(GeminiClient::class, $gemini);

        $conversation = app(ChannelConversationService::class)->findOrCreate(
            ChannelConversation::CHANNEL_MESSENGER,
            'PSID_GEM',
        );
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_gem',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            // Phone is required locally first; Gemini only fills remaining gaps.
            'body' => "01712345678\nplease send this",
            'sent_at' => now(),
        ]);

        $draft = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertNotNull($draft);
        $this->assertSame('Sajida', $draft->name);
        $this->assertSame('01712345678', $draft->phone);
        $this->assertSame(2, (int) $draft->items->first()->quantity);
        $this->assertSame($product->id, (int) $draft->items->first()->product_id);
        $this->assertSame('local+gemini', $draft->ai_parse_meta['source'] ?? null);
        $this->assertContains('gemini_gap_fill_used', $draft->ai_parse_meta['weak_points'] ?? []);
    }

    public function test_draft_truncates_overlong_address_instead_of_failing_sync(): void
    {
        $longAddress = str_repeat('House 12 Road 4 Banani sector, ', 20)
            .'Thikana hotse Chittagong';

        $this->assertGreaterThan(255, mb_strlen($longAddress));

        config(['gemini.api_key' => null]);

        $conversation = app(ChannelConversationService::class)->findOrCreate(
            ChannelConversation::CHANNEL_MESSENGER,
            'PSID_LONG_ADDR',
        );
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_long_addr',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => "01831066963\n".$longAddress,
            'sent_at' => now(),
        ]);

        $draft = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertNotNull($draft);
        $this->assertSame(Order::STATUS_DRAFT, $draft->status);
        $this->assertLessThanOrEqual(255, mb_strlen((string) $draft->address));
        $this->assertSame('01831066963', $draft->phone);
        $this->assertNull($draft->customer_note);
    }

    public function test_local_parse_does_not_dump_chat_chatter_into_address(): void
    {
        config(['gemini.api_key' => null]);

        $lines = [
            'Ei 2ta nite chai',
            '01831066963',
            'valo hobe nk',
            'Parsel pawa pore ki valo na hle ferot pathate pari',
            'Mane age delivery chars dite hbe nk',
            'Age niyesi tkhntw ak sathe parsel pawa pore na dite hotse',
            'Amr diye r ki',
            'Jii',
            'Acha',
            'Confrom kra jabe',
            'Akhn',
            'Abar Valo na hole ritan krbo',
            'Koidin lagte pare',
            'Apu',
            'Thikana hotse Chittagong',
            'এডভান্স করতে হবে?',
            str_repeat('extra chat line that fills address beyond limit ', 8),
        ];

        $body = implode("\n", $lines);

        $conversation = app(ChannelConversationService::class)->findOrCreate(
            ChannelConversation::CHANNEL_MESSENGER,
            'PSID_HEUR_LONG',
        );
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_heur_long',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => $body,
            'sent_at' => now(),
        ]);

        $draft = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertNotNull($draft);
        $this->assertSame(Order::STATUS_DRAFT, $draft->status);
        $this->assertSame('01831066963', $draft->phone);
        $this->assertNull($draft->customer_note);
        $this->assertStringContainsString('Chittagong', (string) $draft->address);
        $this->assertStringNotContainsString('valo hobe nk', (string) $draft->address);
        $this->assertStringNotContainsString('extra chat line', (string) $draft->address);
        $this->assertLessThanOrEqual(255, mb_strlen((string) $draft->address));
        $this->assertSame('local', $draft->ai_parse_meta['source'] ?? null);
        $this->assertNotEmpty($draft->ai_parse_meta['weak_points'] ?? []);
        $this->assertContains('chatty_transcript_discarded', $draft->ai_parse_meta['weak_points']);
    }

    public function test_historic_inbound_messages_do_not_create_ai_draft(): void
    {
        config(['gemini.api_key' => null]);

        $conversation = app(ChannelConversationService::class)->findOrCreate(
            ChannelConversation::CHANNEL_MESSENGER,
            'PSID_OLD_CHAT',
        );
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_old_1',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => "Old Customer\n01627237432\nMirpur, Dhaka\nSilk Kurti",
            'sent_at' => now()->subYears(2),
        ]);

        $draft = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertNull($draft);
        $this->assertNull($conversation->fresh()->draft_order_id);
        $this->assertSame(0, Order::query()->where('status', Order::STATUS_DRAFT)->count());
    }

    public function test_new_greeting_does_not_rebuild_draft_from_historic_chat(): void
    {
        config(['gemini.api_key' => null]);

        $conversation = app(ChannelConversationService::class)->findOrCreate(
            ChannelConversation::CHANNEL_MESSENGER,
            'PSID_GREETING',
            ['customer_name' => 'Historic'],
        );
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_hist_order',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => "Historic Buyer\n01627237432\nOld address from 2022\nSilk Kurti",
            'sent_at' => now()->subYears(1),
        ]);
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_hi_now',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'hi',
            'sent_at' => now(),
        ]);

        $draft = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertNull($draft);
        $this->assertSame(0, Order::query()->where('status', Order::STATUS_DRAFT)->count());
    }

    public function test_recent_order_message_still_creates_ai_draft(): void
    {
        config(['gemini.api_key' => null]);

        $this->product(['name' => 'Silk Kurti']);

        $conversation = app(ChannelConversationService::class)->findOrCreate(
            ChannelConversation::CHANNEL_MESSENGER,
            'PSID_RECENT_ORDER',
        );
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_old_noise',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'random old chatter without order details',
            'sent_at' => now()->subYears(2),
        ]);
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_new_order',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => "Nila\n01627237432\nBanani, Dhaka\nSilk Kurti",
            'sent_at' => now()->subHour(),
        ]);

        $draft = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertNotNull($draft);
        $this->assertSame('Nila', $draft->name);
        $this->assertSame('01627237432', $draft->phone);
        $this->assertNull($draft->customer_note);
        $this->assertStringNotContainsString('random old chatter', (string) ($draft->ai_parse_meta['raw_text'] ?? ''));
    }

    public function test_inbound_product_image_auto_matches_catalog_hash(): void
    {
        config([
            'gemini.api_key' => null,
            'facebook.messenger.page_access_token' => 'page-token',
            'channels.ai_draft.image_min_bytes' => 100,
        ]);

        $product = $this->product(['name' => 'Hash Match Kurti']);
        $bytes = $this->makeTestJpegBytes(color: [180, 40, 40]);
        $hash = app(ProductImageHashService::class)->hashBinary($bytes);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'img/products/hash-match-test.jpg',
            'is_primary' => true,
            'sort_order' => 0,
            'perceptual_hash' => $hash,
            'match_signature' => $this->matchSignatureFor($bytes),
        ]);

        Http::fake([
            'https://lookaside.fbsbx.com/*' => Http::response($bytes, 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $conversation = app(ChannelConversationService::class)->findOrCreate(
            ChannelConversation::CHANNEL_MESSENGER,
            'PSID_IMG_MATCH',
            ['customer_name' => 'Image Buyer'],
        );
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_img_text',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => "Image Buyer\n01627237432\nBanani, Dhaka",
            'sent_at' => now()->subMinute(),
        ]);
        app(ChannelConversationService::class)->storeMessage($conversation, [
            'external_message_id' => 'm_img_photo',
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => null,
            'media_url' => 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=999',
            'media_mime' => 'image/jpeg',
            'sent_at' => now(),
        ]);

        $draft = app(ChannelOrderDraftService::class)
            ->syncDraftFromConversation($conversation->fresh(['messages']));

        $this->assertNotNull($draft);
        $this->assertSame($product->id, (int) $draft->items->first()->product_id);
        $this->assertSame('local+image', $draft->ai_parse_meta['source'] ?? null);
        $this->assertNotEmpty($draft->ai_parse_meta['image_matches'] ?? []);
    }

    /**
     * @param  array{0:int,1:int,2:int}  $color
     */
    private function makeTestJpegBytes(array $color): string
    {
        $image = imagecreatetruecolor(64, 64);
        $paint = imagecolorallocate($image, $color[0], $color[1], $color[2]);
        imagefilledrectangle($image, 0, 0, 63, 63, $paint);
        // Distinct pattern so hashes differ across colors.
        $accent = imagecolorallocate($image, 255 - $color[0], 255 - $color[1], 255 - $color[2]);
        imagefilledrectangle($image, 8, 8, 40, 40, $accent);

        ob_start();
        imagejpeg($image, null, 90);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    public function test_discard_draft_does_not_change_stock(): void
    {
        $product = $this->product(['stock_quantity' => 8]);
        $conversation = ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'PSID_DISCARD',
            'last_inbound_at' => now(),
        ]);

        $draft = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '5001',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
            'channel_conversation_id' => $conversation->id,
        ]);
        $draft->items()->create([
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 3,
            'price' => 1200,
            'purchase_price' => 500,
            'base_price' => 1200,
            'line_total' => 3600,
            'commission_rate' => 0,
            'commission_earned' => 0,
        ]);
        $conversation->update(['draft_order_id' => $draft->id]);

        app(ChannelOrderDraftService::class)->discard($draft);

        $this->assertNull(Order::query()->find($draft->id));
        $this->assertNull($conversation->fresh()->draft_order_id);
        $this->assertSame(8, $product->fresh()->stock_quantity);
    }

    public function test_bulk_discard_selected_ai_drafts_in_admin_orders(): void
    {
        $this->actingAs($this->adminUser());

        $draftA = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '5101',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
        ]);
        $draftB = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '5102',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
        ]);
        $draftKeep = $this->baseOrder([
            'status' => Order::STATUS_DRAFT,
            'order_number' => '5103',
            'placed_via' => Order::PLACED_VIA_MESSENGER,
        ]);

        Livewire::test(AdminOrders::class, ['segment' => 'draft-ai'])
            ->set('selected', [$draftA->id, $draftB->id])
            ->assertSeeHtml('wire:click="discardSelectedDrafts"')
            ->call('discardSelectedDrafts')
            ->assertSet('selected', []);

        $this->assertNull(Order::query()->find($draftA->id));
        $this->assertNull(Order::query()->find($draftB->id));
        $this->assertNotNull(Order::query()->find($draftKeep->id));
    }
}
