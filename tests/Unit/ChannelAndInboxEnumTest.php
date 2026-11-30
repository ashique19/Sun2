<?php

namespace Tests\Unit;

use App\Enums\ChannelType;
use App\Enums\InboxIntent;
use App\Models\ChannelConversation;
use App\Services\Channels\InboxQuickReplyMatcher;
use PHPUnit\Framework\TestCase;

class ChannelAndInboxEnumTest extends TestCase
{
    public function test_channel_type_enum_cases_and_values(): void
    {
        $this->assertSame('messenger', ChannelType::Messenger->value);
        $this->assertSame('whatsapp', ChannelType::WhatsApp->value);

        $this->assertSame(ChannelConversation::CHANNEL_MESSENGER, ChannelType::Messenger->value);
        $this->assertSame(ChannelConversation::CHANNEL_WHATSAPP, ChannelType::WhatsApp->value);

        $this->assertNotEmpty(ChannelType::Messenger->label());
        $this->assertNotEmpty(ChannelType::WhatsApp->label());

        $this->assertEqualsCanonicalizing(['messenger', 'whatsapp'], ChannelType::values());
    }

    public function test_inbox_intent_enum_cases_and_values(): void
    {
        $this->assertSame('price', InboxIntent::Price->value);
        $this->assertSame('delivery', InboxIntent::Delivery->value);
        $this->assertSame('order', InboxIntent::Order->value);
        $this->assertSame('negotiate', InboxIntent::Negotiate->value);
        $this->assertSame('greeting', InboxIntent::Greeting->value);
        $this->assertSame('color_guarantee', InboxIntent::ColorGuarantee->value);

        $this->assertSame(InboxQuickReplyMatcher::INTENT_PRICE, InboxIntent::Price->value);
        $this->assertSame(InboxQuickReplyMatcher::INTENT_DELIVERY, InboxIntent::Delivery->value);
        $this->assertSame(InboxQuickReplyMatcher::INTENT_ORDER, InboxIntent::Order->value);
        $this->assertSame(InboxQuickReplyMatcher::INTENT_NEGOTIATE, InboxIntent::Negotiate->value);

        $this->assertNotEmpty(InboxIntent::Price->label());
        $this->assertNotEmpty(InboxIntent::Delivery->label());
    }
}
