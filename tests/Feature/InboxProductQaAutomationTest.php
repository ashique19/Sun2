<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Material;
use App\Models\Product;
use App\Services\Channels\ChannelReplyService;
use App\Services\Channels\InboxProductQaAutomationService;
use App\Support\CategoryKnowledgeQuestions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class InboxProductQaAutomationTest extends TestCase
{
    use RefreshDatabase;

    private function createConversation(): ChannelConversation
    {
        return ChannelConversation::query()->create([
            'channel' => ChannelConversation::CHANNEL_MESSENGER,
            'external_user_id' => 'ext-'.uniqid(),
            'customer_name' => 'Test Customer',
            'last_inbound_at' => now(),
        ]);
    }

    public function test_replies_with_material_qa_overriding_category_qa_and_falls_back_to_category_qa(): void
    {
        $category = Category::query()->create([
            'name' => 'Nupur Collection',
            'slug' => 'nupur-collection',
            'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers([
                'color_guarantee' => 'সাধারণ কালার কেয়ার।',
                'size_fit' => 'নুপুর ফ্রি সাইজ, সব পায়েই সুন্দর ফিট হবে।',
            ]),
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $brass = Material::query()->create([
            'name' => 'অরিজিনাল পিতল',
            'unit' => 'pcs',
            'unit_cost' => 100,
            'stock_quantity' => 50,
            'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers([
                'color_guarantee' => 'অরিজিনাল পিতলের কালার দীর্ঘদিন ভালো থাকে, পানি এড়িয়ে চললে আরও ভালো থাকবে।',
            ]),
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Brass Nupur',
            'slug' => 'brass-nupur',
            'price' => 800,
            'purchase_price' => 300,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $product->materials()->attach($brass->id, ['quantity' => 1, 'is_primary' => true]);

        $conversation = $this->createConversation();
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'matched_product_id' => $product->id,
            'sent_at' => now()->subMinute(),
        ]);

        $colorInbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'কালার কি নষ্ট হবে?',
            'sent_at' => now(),
        ]);

        $sizeInbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'সাইজ কেমন হবে?',
            'sent_at' => now(),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldReceive('sendText')
            ->twice()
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

        $service = app(InboxProductQaAutomationService::class);

        $colorReply = $service->reply($conversation, $colorInbound);
        $this->assertNotNull($colorReply);
        $this->assertSame('অরিজিনাল পিতলের কালার দীর্ঘদিন ভালো থাকে, পানি এড়িয়ে চললে আরও ভালো থাকবে।', $colorReply->body);

        $sizeReply = $service->reply($conversation, $sizeInbound);
        $this->assertNotNull($sizeReply);
        $this->assertSame('নুপুর ফ্রি সাইজ, সব পায়েই সুন্দর ফিট হবে।', $sizeReply->body);
    }

    public function test_matches_custom_question_added_to_question_bank(): void
    {
        $custom = CategoryKnowledgeQuestions::add('জোড়া নাকি সিঙ্গেল?');

        $category = Category::query()->create([
            'name' => 'Nupur Collection',
            'slug' => 'nupur-collection-custom',
            'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers([
                $custom['id'] => 'জি আপু, এক জোড়া (২ পিস)।',
            ]),
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Oxi Nupur',
            'slug' => 'oxi-nupur',
            'price' => 600,
            'purchase_price' => 200,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        $conversation = $this->createConversation();
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'matched_product_id' => $product->id,
            'sent_at' => now()->subMinute(),
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'এটা কি জোড়া নাকি?',
            'sent_at' => now(),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldReceive('sendText')
            ->once()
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

        $sent = app(InboxProductQaAutomationService::class)->reply($conversation, $inbound);

        $this->assertNotNull($sent);
        $this->assertSame('জি আপু, এক জোড়া (২ পিস)।', $sent->body);
    }

    public function test_address_message_with_anjoli_name_does_not_trigger_water_care(): void
    {
        $text = 'অন্জলী ত্রিপুরা, গ্রাম সোনাইছড়ি ত্রিপুরা পাড়া,উপজেলা আলীকদম, চিনারী বাজার, জেলা,বান্দরবান, যোগাযোগ মোবাইল নাম্বার 0 1 8 3 0 3 0 4 0 7 9।';

        $matched = CategoryKnowledgeQuestions::matchQuestionId($text, ['water_care', 'color_guarantee', 'material', 'size_fit']);

        $this->assertNull($matched);
    }

    public function test_does_not_reply_when_no_recent_product_in_session(): void
    {
        $category = Category::query()->create([
            'name' => 'পাহাড়ি আলছড়া',
            'slug' => 'pahari-alchora-old',
            'ai_reply_notes' => CategoryKnowledgeQuestions::encodeAnswers([
                'water_care' => 'পানি লাগলে মুছে নিবেন।',
            ]),
            'is_active' => true,
            'is_homepage' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Old Necklace',
            'slug' => 'old-necklace',
            'price' => 1000,
            'purchase_price' => 400,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        $conversation = $this->createConversation();
        ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'matched_product_id' => $product->id,
            'sent_at' => now()->subHours(25),
        ]);

        $inbound = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'পানি লাগলে নষ্ট হবে?',
            'sent_at' => now(),
        ]);

        $replies = Mockery::mock(ChannelReplyService::class);
        $replies->shouldNotReceive('sendText');
        $this->app->instance(ChannelReplyService::class, $replies);

        $sent = app(InboxProductQaAutomationService::class)->reply($conversation, $inbound);

        $this->assertNull($sent);
    }

    public function test_color_availability_query_does_not_trigger_color_guarantee(): void
    {
        $this->assertNull(CategoryKnowledgeQuestions::matchQuestionId('Golden colour available?', ['color_guarantee']));
        $this->assertNull(CategoryKnowledgeQuestions::matchQuestionId('অন্য কালার আছে?', ['color_guarantee']));
        $this->assertSame('color_guarantee', CategoryKnowledgeQuestions::matchQuestionId('কালার গ্যারান্টি আছে?', ['color_guarantee']));
        $this->assertSame('color_guarantee', CategoryKnowledgeQuestions::matchQuestionId('কালার নষ্ট হবে কি?', ['color_guarantee']));
    }
}
