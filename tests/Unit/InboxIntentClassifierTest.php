<?php

namespace Tests\Unit;

use App\Enums\InboxIntent;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Services\Admin\GeminiClient;
use App\Services\Channels\InboxIntentClassifier;
use App\Services\Channels\InboxQuickReplyMatcher;
use App\Services\Channels\Text\BanglishNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InboxIntentClassifierTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function returns_empty_when_gemini_is_not_configured(): void
    {
        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldReceive('isConfigured')->once()->andReturn(false);

        $classifier = new InboxIntentClassifier($gemini, new BanglishNormalizer);
        $result = $classifier->classify('kalo hoye jabe naki apu?');

        $this->assertNull($result['intent']);
        $this->assertSame(0.0, $result['confidence']);
    }

    #[Test]
    public function classifies_messy_banglish_compound_question_and_sanitizes_response(): void
    {
        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldReceive('isConfigured')->once()->andReturn(true);
        $gemini->shouldReceive('generateJson')->once()->andReturn([
            'intent' => 'color_guarantee',
            'confidence' => 0.92,
            'secondary_intent' => 'delivery',
            'reason' => 'Customer asks if color fades and asks delivery charge.',
        ]);

        $classifier = new InboxIntentClassifier($gemini, new BanglishNormalizer);
        $result = $classifier->classify('clor jabe nki ar dlvry crg kt?');

        $this->assertSame(InboxIntent::ColorGuarantee->value, $result['intent']);
        $this->assertSame(InboxIntent::Delivery->value, $result['secondary_intent']);
        $this->assertSame(0.92, $result['confidence']);
    }

    #[Test]
    public function maps_unknown_or_other_intent_to_null(): void
    {
        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldReceive('isConfigured')->once()->andReturn(true);
        $gemini->shouldReceive('generateJson')->once()->andReturn([
            'intent' => 'other',
            'confidence' => 0.85,
            'secondary_intent' => 'invalid_intent',
            'reason' => 'Order status inquiry.',
        ]);

        $classifier = new InboxIntentClassifier($gemini, new BanglishNormalizer);
        $result = $classifier->classify('amar parcel kothay?');

        $this->assertNull($result['intent']);
        $this->assertNull($result['secondary_intent']);
    }

    #[Test]
    public function matcher_surfaces_llm_suggestion_when_flag_is_enabled_and_local_rules_miss(): void
    {
        config()->set('channels.inbox.llm_intent_fallback', true);

        $classifier = Mockery::mock(InboxIntentClassifier::class);
        $classifier->shouldReceive('classify')
            ->once()
            ->with('apu amar bashay pathate koto khroch porbe?', [])
            ->andReturn([
                'intent' => InboxIntent::Delivery->value,
                'confidence' => 0.88,
                'secondary_intent' => null,
                'reason' => 'Asking delivery cost to home.',
            ]);
        $this->app->instance(InboxIntentClassifier::class, $classifier);

        $conversation = new ChannelConversation(['channel' => ChannelConversation::CHANNEL_MESSENGER]);
        $message = new ChannelMessage([
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'apu amar bashay pathate koto khroch porbe?',
            'sent_at' => now(),
        ]);
        $message->id = 999;
        $conversation->setRelation('messages', collect([$message]));

        $replies = [
            [
                'id' => 'qr-delivery',
                'label' => InboxQuickReplyMatcher::DELIVERY_CHARGE_LABEL,
                'body' => 'ঢাকার ভিতরে ৮০ টাকা, বাইরে ১৩০ টাকা।',
            ],
        ];

        $matches = app(InboxQuickReplyMatcher::class)->matchThread($conversation, $replies);

        $this->assertArrayHasKey(999, $matches);
        $this->assertSame(InboxQuickReplyMatcher::VIA_LLM, $matches[999]['via']);
        $this->assertSame('qr-delivery', $matches[999]['id']);
    }
}
