<?php

namespace Tests\Unit;

use App\Livewire\Admin\Concerns\ManagesProductBom;
use App\Livewire\Admin\Concerns\ManagesProductCostHeads;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductCostHead;
use App\Services\Admin\ProductUnitCostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminProductBomAndCostHeadsTest extends TestCase
{
    use RefreshDatabase;

    private function createHarness(Product $product): object
    {
        return new class($product)
        {
            use ManagesProductBom;
            use ManagesProductCostHeads;

            public ?string $message = null;

            public function __construct(public ?Product $product) {}

            public function ensureProductSaved(): void {}

            public function validate(array $rules): array
            {
                return validator([
                    'bomMaterialId' => $this->bomMaterialId,
                    'bomQuantity' => $this->bomQuantity,
                    'bomIsPrimary' => $this->bomIsPrimary,
                    'costHeadName' => $this->costHeadName,
                    'costHeadAmount' => $this->costHeadAmount,
                ], $rules)->validate();
            }

            public function refreshBom(ProductUnitCostService $costs): void
            {
                $this->product = $costs->recalculate($this->product->fresh());
            }
        };
    }

    public function test_bom_can_be_added_updated_and_removed(): void
    {
        $product = Product::query()->create([
            'name' => 'Dress',
            'slug' => 'dress',
            'price' => 1200,
            'purchase_price' => 300,
            'stock_quantity' => 10,
        ]);
        $material = Material::query()->create([
            'name' => 'Lace',
            'unit' => 'm',
            'unit_cost' => 50,
            'stock_quantity' => 20,
        ]);

        $costs = app(ProductUnitCostService::class);
        $harness = $this->createHarness($product);

        $harness->bomMaterialId = $material->id;
        $harness->bomQuantity = '3';
        $harness->bomIsPrimary = true;
        $harness->addBomMaterial($costs);

        $this->assertTrue($product->fresh()->materials()->where('materials.id', $material->id)->exists());
        $this->assertSame(150.0, (float) $product->fresh()->unit_cost);

        $harness->updateBomQuantity($material->id, '4', $costs);
        $this->assertSame(200.0, (float) $product->fresh()->unit_cost);

        $harness->removeBomMaterial($material->id, $costs);
        $this->assertFalse($product->fresh()->materials()->where('materials.id', $material->id)->exists());
    }

    public function test_cost_heads_can_be_added_and_removed(): void
    {
        $product = Product::query()->create([
            'name' => 'Saree',
            'slug' => 'saree',
            'price' => 1500,
            'purchase_price' => 500,
            'stock_quantity' => 5,
        ]);

        $costs = app(ProductUnitCostService::class);
        $harness = $this->createHarness($product);

        $harness->costHeadName = 'Printing';
        $harness->costHeadAmount = '120';
        $harness->addCostHead($costs);

        $head = ProductCostHead::query()->where('product_id', $product->id)->first();
        $this->assertNotNull($head);
        $this->assertSame('Printing', $head->name);
        $this->assertSame(120.0, (float) $head->amount);

        $harness->removeCostHead($head->id, $costs);
        $this->assertNull(ProductCostHead::query()->where('product_id', $product->id)->first());
    }
}
