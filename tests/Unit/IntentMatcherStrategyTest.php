<?php

namespace Tests\Unit;

use App\Services\Channels\Matchers\ColorGuaranteeIntentMatcher;
use App\Services\Channels\Matchers\DeliveryIntentMatcher;
use App\Services\Channels\Matchers\GreetingIntentMatcher;
use App\Services\Channels\Matchers\PriceIntentMatcher;
use PHPUnit\Framework\TestCase;

class IntentMatcherStrategyTest extends TestCase
{
    public function test_price_matcher_detects_price_cues(): void
    {
        $matcher = new PriceIntentMatcher;

        $this->assertSame('price', $matcher->intent());
        $this->assertTrue($matcher->matches('দাম কত?'));
        $this->assertTrue($matcher->matches('price please'));
        $this->assertTrue($matcher->matches('eta koto tk?'));
        $this->assertFalse($matcher->matches('ভালো আছেন?'));
    }

    public function test_delivery_matcher_detects_delivery_cues(): void
    {
        $matcher = new DeliveryIntentMatcher;

        $this->assertSame('delivery', $matcher->intent());
        $this->assertTrue($matcher->matches('kobe pabo?'));
        $this->assertTrue($matcher->matches('delivery charge koto?'));
        $this->assertTrue($matcher->matches('কবে পাবো?'));
        $this->assertFalse($matcher->matches('hi hello'));
    }

    public function test_greeting_matcher_detects_hi_and_hellos(): void
    {
        $matcher = new GreetingIntentMatcher;

        $this->assertSame('greeting', $matcher->intent());
        $this->assertTrue($matcher->matches('hi'));
        $this->assertTrue($matcher->matches('Hello'));
        $this->assertTrue($matcher->matches('hlw'));
        $this->assertFalse($matcher->matches('dam koto'));
    }

    public function test_color_guarantee_matcher_detects_color_queries(): void
    {
        $matcher = new ColorGuaranteeIntentMatcher;

        $this->assertSame('color_guarantee', $matcher->intent());
        $this->assertTrue($matcher->matches('কালার গ্যারান্টি আছে?'));
        $this->assertTrue($matcher->matches('color guarantee hobe?'));
        $this->assertFalse($matcher->matches('order korte chai'));
    }
}
