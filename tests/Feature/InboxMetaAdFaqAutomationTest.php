<?php

namespace Tests\Feature;

use App\Services\Channels\InboxMetaAdFaqAutomationService;
use Tests\TestCase;

class InboxMetaAdFaqAutomationTest extends TestCase
{
    public function test_matches_all_four_pitoler_nupur_meta_ad_questions(): void
    {
        $q1 = InboxMetaAdFaqAutomationService::matchReply('পিতলের নুপুরের দাম ও চার্জ?');
        $this->assertNotNull($q1);
        $this->assertSame('nupur_price_and_charge', $q1['key']);
        $this->assertStringContainsString('https://sundoritoma.com/category/nupur-collection', $q1['body']);
        $this->assertStringContainsString('৮০', $q1['body']);
        $this->assertStringContainsString('১২০', $q1['body']);

        $q2 = InboxMetaAdFaqAutomationService::matchReply('নুপুরের পরিষ্কার করব কিভাবে ?');
        $this->assertNotNull($q2);
        $this->assertSame('nupur_cleaning', $q2['key']);
        $this->assertStringContainsString('তেঁতুলের পানিতে', $q2['body']);

        $q3 = InboxMetaAdFaqAutomationService::matchReply('কিভাবে অর্ডার করতে পারি?');
        $this->assertNotNull($q3);
        $this->assertSame('nupur_how_to_order', $q3['key']);
        $this->assertStringContainsString('https://sundoritoma.com/category/nupur-collection', $q3['body']);

        $q4 = InboxMetaAdFaqAutomationService::matchReply('নুপুরের সাইজ কত ?');
        $this->assertNotNull($q4);
        $this->assertSame('nupur_size', $q4['key']);
        $this->assertStringContainsString('১২ ইঞ্চি', $q4['body']);
    }

    public function test_matches_nupur_or_payel_collection_and_more_photos_queries(): void
    {
        foreach ([
            'apnader kache ki ki design er nupur ba payel ache?',
            'নুপুরের আরো ছবি দেখান',
            'payel collection ache?',
            'more photos of nupur please',
            'পায়েলের কালেকশন দেখতে চাই',
        ] as $query) {
            $match = InboxMetaAdFaqAutomationService::matchReply($query);
            $this->assertNotNull($match, "Expected match for: {$query}");
            $this->assertSame('nupur_collection_link', $match['key']);
            $this->assertStringContainsString('https://sundoritoma.com/category/nupur-collection', $match['body']);
        }
    }

    public function test_matches_same_as_photo_product_queries(): void
    {
        foreach ([
            'Same to same product pabo to?',
            'হুবহু ছবির মতো পাবো তো?',
            'chobir moto hobe to?',
            'same as picture?',
            'exact same product pabo?',
        ] as $query) {
            $match = InboxMetaAdFaqAutomationService::matchReply($query);
            $this->assertNotNull($match, "Expected match for: {$query}");
            $this->assertSame('same_as_photo_assurance', $match['key']);
            $this->assertSame('জি, হুবহু ছবির মতো প্রোডাক্টই পাবেন।', $match['body']);
        }
    }

    public function test_does_not_match_unrelated_queries(): void
    {
        $this->assertNull(InboxMetaAdFaqAutomationService::matchReply('ঝুমকার দাম কত?'));
        $this->assertNull(InboxMetaAdFaqAutomationService::matchReply('অর্ডার কনফার্ম করুন'));
        $this->assertNull(InboxMetaAdFaqAutomationService::matchReply('nupur dam koto?'));
    }
}
