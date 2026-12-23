<?php

namespace Tests\Feature;

use App\Services\Channels\InboxStockAvailabilityAutomationService;
use Tests\TestCase;

class InboxStockAvailabilityGuardTest extends TestCase
{
    public function test_generic_new_product_inquiry_does_not_trigger_stock_availability_reply(): void
    {
        $service = app(InboxStockAvailabilityAutomationService::class);

        // Conversation 7832: customer asking for a different product ("কমলের ভিসা পাওয়া যাবে")
        $this->assertFalse($service->looksLikeAvailabilityAsk('কমলের ভিসা পাওয়া যাবে'));
        $this->assertFalse($service->looksLikeAvailabilityAsk('কোমরের বিছা পাওয়া যাবে?'));
        $this->assertFalse($service->looksLikeAvailabilityAsk('পিতলের নূপুর পাওয়া যাবে'));
    }

    public function test_direct_stock_availability_asks_still_match(): void
    {
        $service = app(InboxStockAvailabilityAutomationService::class);

        $this->assertTrue($service->looksLikeAvailabilityAsk('পাওয়া যাবে?'));
        $this->assertTrue($service->looksLikeAvailabilityAsk('এটা কি পাওয়া যাবে?'));
        $this->assertTrue($service->looksLikeAvailabilityAsk('এইটা কি পাওয়া যাবে আপু'));
        $this->assertTrue($service->looksLikeAvailabilityAsk('স্টকে আছে?'));
        $this->assertTrue($service->looksLikeAvailabilityAsk('available?'));
    }
}
