<?php

namespace Tests\Unit;

use App\Models\Category;
use App\Models\Product;
use App\Services\Channels\InboxPriceQueryAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BanglePiecePairNoteTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function formats_piece_and_pair_bangla_price_note_for_bangles_priced_per_piece(): void
    {
        $bangles = Category::query()->create([
            'name' => 'Bangles',
            'slug' => 'bangles',
            'is_active' => true,
        ]);

        $pieceBangle = Product::query()->create([
            'category_id' => $bangles->id,
            'name' => 'Gold Plated Churi',
            'slug' => 'gold-plated-churi',
            'price' => 250,
            'price_unit' => 'piece',
            'purchase_price' => 100,
            'stock_quantity' => 10,
            'is_published' => true,
        ]);
        $pieceBangle->load('category');

        $pairBangle = Product::query()->create([
            'category_id' => $bangles->id,
            'name' => 'Pair Churi',
            'slug' => 'pair-churi',
            'price' => 500,
            'price_unit' => 'pair',
            'purchase_price' => 200,
            'stock_quantity' => 10,
            'is_published' => true,
        ]);
        $pairBangle->load('category');

        $service = app(InboxPriceQueryAutomationService::class);

        $this->assertSame(
            "১ পিসের দাম ২৫০ টাকা।\n১ জোড়ার দাম ৫০০ টাকা।",
            $service->banglePiecePairNote($pieceBangle),
        );
        $this->assertNull($service->banglePiecePairNote($pairBangle));
    }
}
