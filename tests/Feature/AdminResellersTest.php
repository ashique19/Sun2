<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminResellers;
use App\Models\AdminAttentionItem;
use App\Models\Order;
use App\Models\ResellerWalletEntry;
use App\Models\User;
use App\Services\Admin\AdminAttentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminResellersTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        return $admin;
    }

    #[Test]
    public function pending_tab_is_default_and_approving_creates_active_reseller(): void
    {
        $admin = $this->adminUser();
        app(AdminAttentionService::class)->recordSystemAlert(
            fingerprint: 'reseller_app:'.sha1('01711223344'),
            title: 'New Reseller Application: Tania Akter',
            description: '01711223344 · Page: Tania Jewels · Dhaka',
            data: [
                'source' => 'reseller_application',
                'name' => 'Tania Akter',
                'phone' => '01711223344',
                'page_name' => 'Tania Jewels',
                'city' => 'Dhaka',
            ],
        );

        $item = AdminAttentionItem::query()->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.users.resellers'))
            ->assertOk()
            ->assertSee('Tania Akter')
            ->assertSee('Tania Jewels');

        Livewire::actingAs($admin)
            ->test(AdminResellers::class)
            ->assertSet('tab', 'pending')
            ->call('selectApplication', $item->id)
            ->assertSet('selectedApplicationId', $item->id)
            ->assertSee('Back to Pending list')
            ->assertSee('Approve Reseller')
            ->call('approveApplication', $item->id)
            ->assertSet('selectedApplicationId', null)
            ->assertSee('Reseller account created for Tania Akter');

        $this->assertNotNull($item->fresh()->resolved_at);

        $reseller = User::query()->where('phone', '01711223344')->first();
        $this->assertNotNull($reseller);
        $this->assertTrue($reseller->hasRole('reseller'));
        $this->assertTrue((bool) $reseller->is_active);
    }

    #[Test]
    public function clicking_reseller_shows_detail_with_active_orders_history_and_withdraw_tabs(): void
    {
        $admin = $this->adminUser();
        Role::findOrCreate('reseller');
        $reseller = User::factory()->create([
            'name' => 'Nusrat Jahan',
            'phone' => '01812345678',
            'is_active' => true,
        ]);
        $reseller->assignRole('reseller');

        Order::query()->create([
            'order_number' => 'RS-ACTIVE-1',
            'reseller_id' => $reseller->id,
            'name' => 'Buyer One',
            'phone' => '01700000001',
            'address' => 'Dhaka',
            'status' => 'processing',
            'subtotal' => 800,
            'total' => 800,
            'placed_at' => now(),
        ]);

        Order::query()->create([
            'order_number' => 'RS-DONE-2',
            'reseller_id' => $reseller->id,
            'name' => 'Buyer Two',
            'phone' => '01700000002',
            'address' => 'Dhaka',
            'status' => 'delivered',
            'subtotal' => 1000,
            'total' => 1000,
            'placed_at' => now()->subDay(),
        ]);

        ResellerWalletEntry::query()->create([
            'user_id' => $reseller->id,
            'type' => 'payout',
            'amount' => -500,
            'balance_after' => 200,
            'note' => 'bKash payout 01812345678',
            'created_by' => $admin->id,
        ]);

        Livewire::actingAs($admin)
            ->test(AdminResellers::class)
            ->call('setTab', 'active')
            ->assertSee('Nusrat Jahan')
            ->call('selectReseller', $reseller->id)
            ->assertSet('detailTab', 'active_orders')
            ->assertSee('RS-ACTIVE-1')
            ->assertDontSee('RS-DONE-2')
            ->call('setDetailTab', 'order_history')
            ->assertSee('RS-ACTIVE-1')
            ->assertSee('RS-DONE-2')
            ->call('setDetailTab', 'withdraw_history')
            ->assertSee('bKash payout 01812345678')
            ->call('toggleResellerStatus', $reseller->id);

        $this->assertFalse((bool) $reseller->fresh()->is_active);
    }

    public function test_active_reseller_can_send_login_credentials_via_whatsapp(): void
    {
        $admin = $this->adminUser();
        $reseller = User::factory()->create([
            'name' => 'Farhana Akter',
            'phone' => '01799887766',
            'is_active' => true,
        ]);
        $reseller->assignRole('reseller');
        $oldPasswordHash = $reseller->password;

        $component = Livewire::actingAs($admin)
            ->test(AdminResellers::class)
            ->call('setTab', 'active')
            ->assertSee('Send Login on WhatsApp')
            ->call('sendLoginCredentials', $reseller->id)
            ->assertDispatched('open-whatsapp');

        $this->assertNotSame($oldPasswordHash, $reseller->fresh()->password);
        $this->assertStringContainsString('https://wa.me/881799887766?text=', (string) $component->get('approvalWhatsappUrl'));
        $this->assertStringContainsString('New temporary password generated for Farhana Akter', (string) $component->get('statusMessage'));
    }

    public function test_reseller_detail_page_opens_at_separate_url(): void
    {
        $admin = $this->adminUser();
        $reseller = User::factory()->create([
            'name' => 'Mim Akter',
            'phone' => '01755443322',
            'is_active' => true,
        ]);
        $reseller->assignRole('reseller');

        $this->actingAs($admin)
            ->get(route('admin.users.resellers.show', ['reseller' => $reseller->id, 'tab' => 'active']))
            ->assertOk()
            ->assertSee('Mim Akter')
            ->assertSee('01755443322')
            ->assertSee('Back to Active list');
    }
}
