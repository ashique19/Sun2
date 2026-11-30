<?php

namespace App\Livewire\Admin\Concerns;

use App\Models\ProductCostHead;
use App\Services\Admin\ProductUnitCostService;

trait ManagesProductCostHeads
{
    public string $costHeadName = '';

    public string $costHeadAmount = '0';

    public function addCostHead(ProductUnitCostService $costs): void
    {
        $this->ensureProductSaved();

        $validated = $this->validate([
            'costHeadName' => ['required', 'string', 'max:120'],
            'costHeadAmount' => ['required', 'numeric', 'min:0'],
        ]);

        ProductCostHead::query()->create([
            'product_id' => $this->product->id,
            'name' => $validated['costHeadName'],
            'amount' => round((float) $validated['costHeadAmount'], 2),
            'sort_order' => (int) $this->product->costHeads()->max('sort_order') + 1,
        ]);

        $this->refreshBom($costs);
        $this->costHeadName = '';
        $this->costHeadAmount = '0';
        $this->message = 'Cost head added and unit cost recalculated.';
    }

    public function removeCostHead(int $headId, ProductUnitCostService $costs): void
    {
        if (! $this->product) {
            return;
        }

        ProductCostHead::query()
            ->where('product_id', $this->product->id)
            ->whereKey($headId)
            ->delete();

        $this->refreshBom($costs);
        $this->message = 'Cost head removed and unit cost recalculated.';
    }
}
