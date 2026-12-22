<?php

namespace App\Livewire\Admin;

use App\Models\Material;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Admin\JewelryDesignGenerator;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.admin')]
class AdminDesignStudio extends Component
{
    use WithFileUploads;

    /** @var list<int> */
    public array $selectedMaterialIds = [];

    public string $materialSearch = '';

    public string $extraMaterials = '';

    public string $jewelleryType = 'Jhumka / Earrings';

    public string $style = 'Traditional Bengali';

    public mixed $referencePhoto = null;

    public ?string $errorMessage = null;

    public ?string $savedProductUrl = null;

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    /** @var list<string> */
    public array $jewelleryTypes = [
        'Jhumka / Earrings',
        'Choker / Necklace',
        'Nupur / Anklet',
        'Bracelet / Bangle',
        'Ring',
        'Full Set',
    ];

    /** @var list<string> */
    public array $styles = [
        'Traditional Bengali',
        'Minimal Dailywear',
        'Festive / Bridal',
        'Oxidized Boho',
        'Antique Brass',
    ];

    public function toggleMaterial(int $id): void
    {
        if (in_array($id, $this->selectedMaterialIds, true)) {
            $this->selectedMaterialIds = array_values(array_filter(
                $this->selectedMaterialIds,
                static fn (int $m): bool => $m !== $id,
            ));
        } else {
            $this->selectedMaterialIds[] = $id;
        }
    }

    public function clearSelection(): void
    {
        $this->selectedMaterialIds = [];
        $this->extraMaterials = '';
        $this->referencePhoto = null;
        $this->errorMessage = null;
    }

    public function generateDesign(JewelryDesignGenerator $generator): void
    {
        $this->errorMessage = null;
        $this->savedProductUrl = null;

        $materials = Material::query()
            ->whereIn('id', $this->selectedMaterialIds)
            ->orderBy('name')
            ->get();

        $photoBase64 = null;
        $photoMime = null;

        if ($this->referencePhoto) {
            $this->validate([
                'referencePhoto' => 'image|max:6144',
            ]);

            $bytes = file_get_contents($this->referencePhoto->getRealPath());
            if ($bytes !== false && $bytes !== '') {
                $photoBase64 = base64_encode($bytes);
                $photoMime = $this->referencePhoto->getMimeType() ?: 'image/jpeg';
            }
        }

        try {
            $this->result = $generator->generate(
                materials: $materials,
                jewelleryType: $this->jewelleryType,
                style: $this->style,
                extraMaterials: $this->extraMaterials,
                referencePhotoBase64: $photoBase64,
                referencePhotoMime: $photoMime,
            );
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function saveAsDraftProduct(): void
    {
        if (! $this->result) {
            return;
        }

        $title = trim((string) ($this->result['title'] ?? 'New AI Design'));
        $baseSlug = Str::slug($title) ?: 'ai-design-'.now()->format('YmdHis');
        $slug = $baseSlug;
        $counter = 2;
        while (Product::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter++;
        }

        $stepsText = collect($this->result['assembly_steps'] ?? [])
            ->map(fn (string $s, int $i): string => ($i + 1).'. '.$s)
            ->implode("\n");

        $product = Product::query()->create([
            'name' => $title,
            'slug' => $slug,
            'price' => 0,
            'stock_quantity' => 0,
            'is_published' => false,
            'description' => trim((string) ($this->result['concept_summary'] ?? '')).($stepsText !== '' ? "\n\nArtisan Assembly Notes:\n".$stepsText : ''),
        ]);

        // Attach inventory materials from BOM.
        $attach = [];
        foreach ((array) ($this->result['bom'] ?? []) as $idx => $row) {
            if (! empty($row['material_id'])) {
                $attach[(int) $row['material_id']] = [
                    'quantity' => max(0.01, (float) ($row['quantity'] ?? 1)),
                    'is_primary' => $idx === 0,
                ];
            }
        }
        if ($attach !== []) {
            $product->materials()->sync($attach);
        }

        // Save concept image as admin-only reference image so it never shows publicly by accident.
        if (! empty($this->result['image_path'])) {
            ProductImage::query()->create([
                'product_id' => $product->id,
                'path' => (string) $this->result['image_path'],
                'alt' => $title.' (Design Concept)',
                'is_primary' => true,
                'is_admin_only' => true,
                'sort_order' => 1,
            ]);
        }

        $this->savedProductUrl = route('admin.products.edit', $product);
    }

    public function render()
    {
        $materials = Material::query()
            ->when(trim($this->materialSearch) !== '', function ($q): void {
                $q->where('name', 'like', '%'.trim($this->materialSearch).'%');
            })
            ->orderBy('name')
            ->limit(120)
            ->get(['id', 'name', 'unit', 'unit_cost', 'stock_quantity']);

        $selectedMaterials = $this->selectedMaterialIds !== []
            ? Material::query()->whereIn('id', $this->selectedMaterialIds)->orderBy('name')->get(['id', 'name', 'unit_cost'])
            : collect();

        return view('livewire.admin.admin-design-studio', [
            'materials' => $materials,
            'selectedMaterials' => $selectedMaterials,
        ])->title('AI Design Studio — Admin');
    }
}
