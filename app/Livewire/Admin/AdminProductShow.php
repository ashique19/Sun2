<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\InteractsWithAdminProductListFilters;
use App\Models\Category;
use App\Models\Product;
use App\Services\Admin\ProductDuplicator;
use App\Services\Admin\SalesReportService;
use App\Support\AdminAccess;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.admin')]
class AdminProductShow extends Component
{
    use InteractsWithAdminProductListFilters;

    public Product $product;

    public function mount(Product $product): void
    {
        AdminAccess::ensureStaffAdmin();

        $this->hydrateAdminProductListFilters();

        $this->product = $product->load([
            'category:id,name',
            'tags:id,name,group',
            'images' => fn ($q) => $q->where('is_admin_only', false)->orderByDesc('is_primary')->orderBy('sort_order'),
        ]);
    }

    public function duplicateProduct(ProductDuplicator $duplicator): void
    {
        AdminAccess::ensureStaffAdmin();

        $copy = $duplicator->duplicate($this->product);

        $this->redirectRoute('admin.products.edit', $copy, navigate: true);
    }

    public function title(): string
    {
        return $this->product->name;
    }

    public function render(SalesReportService $reports)
    {
        $this->rememberAdminProductListFilters();

        $summary = $reports->productSummary($this->product);
        $channels = $reports->productChannelBreakdown($this->product);
        $rows = $reports->productPerformance($this->product, 48);

        $monthTotals = [
            'sales_volume' => array_sum(array_column($rows, 'sales_volume')),
            'sales_value' => array_sum(array_column($rows, 'sales_value')),
            'delivered_volume' => array_sum(array_column($rows, 'delivered_volume')),
            'delivered_value' => array_sum(array_column($rows, 'delivered_value')),
        ];
        $monthTotals['delivered_pct'] = $monthTotals['sales_volume'] > 0
            ? round(($monthTotals['delivered_volume'] / $monthTotals['sales_volume']) * 100, 1)
            : null;

        return view('livewire.admin.admin-product-show', [
            'summary' => $summary,
            'channels' => $channels,
            'rows' => $rows,
            'monthTotals' => $monthTotals,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'listFilters' => $this->currentAdminProductListFilters(),
        ])->title($this->title());
    }
}
