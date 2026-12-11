<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Livewire\Reseller\ResellerWallet;
use App\Livewire\ResellerProgramPage;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerWalletEntry;
use App\Models\User;
use App\Services\Reseller\ResellerCommissionService;
use App\Services\Reseller\ResellerOrderService;
use App\Services\Reseller\ResellerWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ResellerProgramEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private function createReseller(string $name = 'Reseller One'): User
    {
        Role::findOrCreate('reseller');
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('reseller');

        return $user;
    }

    #[Test]
    public function reseller_portal_routes_enforce_role_and_render_cleanly(): void
    {
        $this->get('/reseller')->assertRedirect();

        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/reseller')->assertForbidden();

        $reseller = $this->createReseller();

        $this->actingAs($reseller)->get(route('reseller.dashboard'))->assertOk();
        $this->actingAs($reseller)->get(route('reseller.orders.progress'))->assertOk();
        $this->actingAs($reseller)->get(route('reseller.orders.history'))->assertOk();
        $this->actingAs($reseller)->get(route('reseller.orders.create'))->assertOk();
        $this->actingAs($reseller)->get(route('reseller.wallet'))->assertOk();
    }

    #[Test]
    public function reseller_can_create_and_view_own_order_but_cannot_view_another_resellers_order(): void
    {
        $resellerA = $this->createReseller('Reseller A');
        $resellerB = $this->createReseller('Reseller B');

        $product = Product::query()->create([
            'name' => 'Gold Jhumka',
            'slug' => 'gold-jhumka-reseller',
            'sku' => 'GJ-R1',
            'price' => 1000,
            'commission' => 100,
            'stock_quantity' => 10,
            'is_published' => true,
            'display_order' => 1,
        ]);

        $this->actingAs($resellerA);
        $orderData = ResellerOrderService::orderAttributesFromForm([
            'name' => 'Buyer One',
            'phone' => '01711000111',
            'address' => 'Dhanmondi, Dhaka',
            'subtotal' => 1000,
            'delivery_charge' => 80,
            'city' => 'Dhaka',
            'area' => 'Dhanmondi',
            'state' => 'Dhaka',
        ]);

        $order = app(ResellerOrderService::class)->create($orderData, [[
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 1000,
            'base_price' => 1000,
            'commission_rate' => 100,
            'purchase_price' => 500,
            'unit_cost' => 500,
            'line_total' => 1000,
            'product_image' => null,
        ]]);

        $this->assertSame(Order::PLACED_VIA_RESELLER, $order->placed_via);
        $this->assertSame($resellerA->id, $order->reseller_id);

        $this->actingAs($resellerA)->get(route('reseller.orders.show', $order))->assertOk();

        $responseB = $this->actingAs($resellerB)->get(route('reseller.orders.show', $order));
        $this->assertTrue(in_array($responseB->status(), [403, 404], true));
    }

    #[Test]
    public function commission_credits_on_delivery_reverses_on_return_and_tracks_payout(): void
    {
        $reseller = $this->createReseller('Reseller Commission');

        $product = Product::query()->create([
            'name' => 'Pearl Necklace',
            'slug' => 'pearl-necklace-reseller',
            'sku' => 'PN-R1',
            'price' => 1200,
            'commission' => 150,
            'stock_quantity' => 10,
            'is_published' => true,
            'display_order' => 1,
        ]);

        $this->actingAs($reseller);
        $orderData = ResellerOrderService::orderAttributesFromForm([
            'name' => 'Buyer Two',
            'phone' => '01711000222',
            'address' => 'Mirpur, Dhaka',
            'subtotal' => 2400,
            'delivery_charge' => 80,
            'city' => 'Dhaka',
            'area' => 'Mirpur',
            'state' => 'Dhaka',
        ]);

        $order = app(ResellerOrderService::class)->create($orderData, [[
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 2,
            'price' => 1200,
            'base_price' => 1200,
            'commission_rate' => 150,
            'purchase_price' => 600,
            'unit_cost' => 600,
            'line_total' => 2400,
            'product_image' => null,
        ]]);

        $order->update(['status' => OrderStatus::Delivered->value]);
        $order->refresh();

        $commissions = app(ResellerCommissionService::class);
        $wallet = app(ResellerWalletService::class);

        // Credit on delivery (2 × 150 = 300), idempotent on repeat call
        $commissions->creditOnDelivered($order);
        $commissions->creditOnDelivered($order);

        $balanceAfterCredit = (float) ResellerWalletEntry::query()
            ->where('user_id', $reseller->id)
            ->orderByDesc('id')
            ->value('balance_after');
        $this->assertSame(300.0, $balanceAfterCredit);

        // Record partial payout of 100 → balance becomes 200
        $wallet->recordPayout($reseller->id, 100.0, 'bKash payout');
        $balanceAfterPayout = (float) ResellerWalletEntry::query()
            ->where('user_id', $reseller->id)
            ->orderByDesc('id')
            ->value('balance_after');
        $this->assertSame(200.0, $balanceAfterPayout);

        // Reversal reverses the 300 credit → balance becomes -100
        $commissions->reverseForOrder($order, 'Returned');
        $balanceAfterReverse = (float) ResellerWalletEntry::query()
            ->where('user_id', $reseller->id)
            ->orderByDesc('id')
            ->value('balance_after');
        $this->assertSame(-100.0, $balanceAfterReverse);
    }

    #[Test]
    public function public_reseller_program_signup_catalog_and_payout_request_work(): void
    {
        // 1. Public /reseller-program page + application creates Admin Attention alert
        $this->get(route('reseller.program'))->assertOk();

        Livewire::test(ResellerProgramPage::class)
            ->set('name', 'Sadia Akter')
            ->set('phone', '01799001122')
            ->set('page_name', 'Sadia Fashion')
            ->set('city', 'Dhaka')
            ->call('submit')
            ->assertSet('submitted', true);

        $this->assertDatabaseHas('admin_attention_items', [
            'title' => 'New Reseller Application: Sadia Akter',
        ]);

        // 2. Reseller Catalog renders in-stock products
        $reseller = $this->createReseller('Catalog Reseller');
        Product::query()->create([
            'name' => 'Oxidized Bangles',
            'slug' => 'oxidized-bangles-cat',
            'sku' => 'OB-C1',
            'price' => 350,
            'commission' => 50,
            'stock_quantity' => 5,
            'is_published' => true,
            'display_order' => 1,
        ]);

        $this->actingAs($reseller)
            ->get(route('reseller.catalog'))
            ->assertOk()
            ->assertSee('Oxidized Bangles');

        // 3. Reseller Payout Request creates Admin Attention alert
        app(ResellerWalletService::class)->append($reseller->id, 500.0, 'commission_credit', null, 'Test credit');
        $reseller->refresh();

        Livewire::actingAs($reseller)
            ->test(ResellerWallet::class)
            ->set('payoutMethod', 'bKash')
            ->set('payoutAccount', '01799887766')
            ->set('payoutAmount', '300')
            ->call('requestPayout')
            ->assertSee('Payout request for');

        $this->assertDatabaseHas('admin_attention_items', [
            'title' => 'Reseller Payout Request: Catalog Reseller (৳ 300)',
        ]);
    }
}
