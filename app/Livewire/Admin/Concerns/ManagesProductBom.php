<?php

namespace App\Livewire\Admin\Concerns;

use App\Services\Admin\ProductUnitCostService;

trait ManagesProductBom
{
    public ?int $bomMaterialId = null;

    public string $bomQuantity = '1';

    public bool $bomIsPrimary = false;

    public function addBomMaterial(ProductUnitCostService $costs): void
    {
        $this->ensureProductSaved();

        $validated = $this->validate([
            'bomMaterialId' => ['required', 'integer', 'exists:materials,id'],
            'bomQuantity' => ['required', 'numeric', 'gt:0'],
            'bomIsPrimary' => ['boolean'],
        ]);

        if ($validated['bomIsPrimary']) {
            $this->product->materials()->newPivotStatement()
                ->where('product_id', $this->product->id)
                ->update(['is_primary' => false]);
        }

        $this->product->materials()->syncWithoutDetaching([
            (int) $validated['bomMaterialId'] => [
                'quantity' => round((float) $validated['bomQuantity'], 3),
                'is_primary' => (bool) $validated['bomIsPrimary'],
            ],
        ]);

        $this->refreshBom($costs);
        $this->bomMaterialId = null;
        $this->bomQuantity = '1';
        $this->bomIsPrimary = false;
        $this->message = 'Material linked and costs recalculated.';
    }

    public function updateBomQuantity(int $materialId, string $quantity, ProductUnitCostService $costs): void
    {
        if (! $this->product) {
            return;
        }

        $qty = max(0.001, (float) $quantity);
        $this->product->materials()->updateExistingPivot($materialId, [
            'quantity' => round($qty, 3),
        ]);
        $this->refreshBom($costs);
    }

    public function setBomPrimary(int $materialId, ProductUnitCostService $costs): void
    {
        if (! $this->product) {
            return;
        }

        $this->product->materials()->newPivotStatement()
            ->where('product_id', $this->product->id)
            ->update(['is_primary' => false]);

        $this->product->materials()->updateExistingPivot($materialId, [
            'is_primary' => true,
        ]);
        $this->refreshBom($costs);
    }

    public function removeBomMaterial(int $materialId, ProductUnitCostService $costs): void
    {
        if (! $this->product) {
            return;
        }

        $this->product->materials()->detach($materialId);
        $this->refreshBom($costs);
        $this->message = 'Material removed and costs recalculated.';
    }
}
