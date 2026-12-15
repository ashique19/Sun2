<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminProducts;
use App\Models\Material;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProductInlineEditTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');

        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function product(): Product
    {
        return Product::query()->create([
            'name' => 'Gold plated jhumka',
            'slug' => 'gold-plated-jhumka',
            'sku' => 'GPJ-1',
            'price' => 980,
            'compare_at_price' => 1400,
            'purchase_price' => 400,
            'commission' => 50,
            'max_discount' => 100,
            'stock_quantity' => 10,
            'is_published' => true,
            'display_order' => 0,
        ]);
    }

    #[Test]
    public function admin_can_inline_edit_price_cost_commission_discount_and_stock_from_product_list(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->product();

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'price', '980')
            ->assertSet('editingProductId', $product->id)
            ->assertSet('editingField', 'price')
            ->set('editingValue', '1250')
            ->call('saveInlineEdit')
            ->assertSet('editingProductId', null);

        $this->assertSame(1250.0, (float) $product->fresh()->price);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'compare_at_price', '1400')
            ->set('editingValue', '1600')
            ->call('saveInlineEdit');

        $this->assertSame(1600.0, (float) $product->fresh()->compare_at_price);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'compare_at_price', '1600')
            ->set('editingValue', '')
            ->call('saveInlineEdit');

        $this->assertNull($product->fresh()->compare_at_price);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'purchase_price', '400')
            ->set('editingValue', '525')
            ->call('saveInlineEdit');

        $this->assertSame(525.0, (float) $product->fresh()->purchase_price);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'commission', '50')
            ->set('editingValue', '75')
            ->call('saveInlineEdit');

        $this->assertSame(75.0, (float) $product->fresh()->commission);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'max_discount', '100')
            ->set('editingValue', '120')
            ->call('saveInlineEdit');

        $this->assertSame(120.0, (float) $product->fresh()->max_discount);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'max_discount', '120')
            ->set('editingValue', '')
            ->call('saveInlineEdit');

        $this->assertNull($product->fresh()->max_discount);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'stock_quantity', '10')
            ->set('editingValue', '3')
            ->call('saveInlineEdit');

        $this->assertSame(3, (int) $product->fresh()->stock_quantity);
    }

    #[Test]
    public function inline_edit_rejects_negative_values_and_unknown_fields(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->product();

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'price', '980')
            ->set('editingValue', '-5')
            ->call('saveInlineEdit')
            ->assertHasErrors(['editingValue']);

        $this->assertSame(980.0, (float) $product->fresh()->price);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'commission', '50')
            ->set('editingValue', '-1')
            ->call('saveInlineEdit')
            ->assertHasErrors(['editingValue']);

        $this->assertSame(50.0, (float) $product->fresh()->commission);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'compare_at_price', '')
            ->set('editingValue', '900')
            ->call('saveInlineEdit')
            ->assertHasErrors(['editingValue']);

        $this->assertSame(1400.0, (float) $product->fresh()->compare_at_price);

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'name', 'Nope')
            ->assertSet('editingProductId', null)
            ->assertSet('editingField', null);
    }

    #[Test]
    public function escape_cancels_inline_edit_without_saving(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->product();

        Livewire::test(AdminProducts::class)
            ->call('startInlineEdit', $product->id, 'stock_quantity', '10')
            ->set('editingValue', '99')
            ->call('cancelInlineEdit')
            ->assertSet('editingProductId', null);

        $this->assertSame(10, (int) $product->fresh()->stock_quantity);
    }

    #[Test]
    public function inline_edit_updates_price_unit(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->product();

        Livewire::test(AdminProducts::class)
            ->assertSee('পিস')
            ->call('startInlineEdit', $product->id, 'price_unit', 'পিস')
            ->set('editingValue', 'মালা+দুল')
            ->call('saveInlineEdit')
            ->assertSet('editingProductId', null)
            ->assertSee('মালা+দুল');

        $this->assertSame('মালা+দুল', $product->fresh()->price_unit);
    }

    #[Test]
    public function quick_material_dropdown_updates_primary_material(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->product();
        $material = Material::query()->create([
            'name' => 'পিতল (Brass)',
            'unit' => 'pcs',
            'unit_cost' => 120,
            'stock_quantity' => 50,
        ]);

        Livewire::test(AdminProducts::class)
            ->call('setPrimaryMaterial', $product->id, $material->id)
            ->assertSee('পিতল (Brass)');

        $this->assertSame($material->id, $product->fresh(['materials'])->materials->first()?->id);

        Livewire::test(AdminProducts::class)
            ->call('setPrimaryMaterial', $product->id, null);

        $this->assertCount(0, $product->fresh(['materials'])->materials);
    }
}
