<?php

namespace Tests\Feature;

use App\Models\ChannelMessage;
use App\Services\Channels\InboxPriceQueryAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboxPriceQueryCombinedTotalGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_multi_item_total_queries_are_excluded_from_single_item_price_ask(): void
    {
        $service = app(InboxPriceQueryAutomationService::class);

        $this->assertTrue($service->looksLikeCombinedTotalAsk('দোনোটা মিলে দাম কত পড়বে'));
        $this->assertTrue($service->looksLikeCombinedTotalAsk('সবগুলো মিলে কত?'));
        $this->assertTrue($service->looksLikeCombinedTotalAsk('দুইটা মিলে কত পরবে'));
        $this->assertTrue($service->looksLikeCombinedTotalAsk('total koto porbe?'));

        $msg = new ChannelMessage([
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'body' => 'দোনোটা মিলে দাম কত পড়বে',
        ]);
        $this->assertFalse($service->isPriceAsk($msg));
    }

    public function test_normal_single_item_price_ask_is_not_blocked(): void
    {
        $service = app(InboxPriceQueryAutomationService::class);

        $this->assertFalse($service->looksLikeCombinedTotalAsk('দাম কত'));
        $this->assertFalse($service->looksLikeCombinedTotalAsk('price please'));
    }
}
