<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminOrderShow;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminOrderShowPaymentDefaultsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function record_payment_form_defaults_to_one_twenty_bkash_advance(): void
    {
        $this->seedPaymentMethods();
        $this->actingAs($this->adminUser());

        Livewire::test(AdminOrderShow::class, ['order' => $this->order()])
            ->assertSet('paymentAmount', '120')
            ->assertSet('paymentMethod', 'bkash')
            ->assertSet('paymentKind', 'advance')
            ->assertSet('paymentNote', '')
            ->assertSeeHtml('placeholder="Internal note"')
            ->assertSeeHtml('value="advance"')
            ->assertSee('bKash');
    }

    #[Test]
    public function recording_a_payment_keeps_the_same_form_defaults(): void
    {
        $this->seedPaymentMethods();
        $this->actingAs($this->adminUser());
        $order = $this->order();

        Livewire::test(AdminOrderShow::class, ['order' => $order])
            ->call('recordPayment')
            ->assertHasNoErrors()
            ->assertSet('paymentAmount', '120')
            ->assertSet('paymentMethod', 'bkash')
            ->assertSet('paymentKind', 'advance')
            ->assertSet('paymentNote', '')
            ->assertSee('Payment recorded.');

        $txn = PaymentTransaction::query()->where('order_id', $order->id)->first();
        $this->assertNotNull($txn);
        $this->assertSame(120.0, (float) $txn->amount);
        $this->assertSame('bkash', $txn->method);
        $this->assertSame('advance', $txn->kind);
    }

    private function seedPaymentMethods(): void
    {
        PaymentMethod::query()->firstOrCreate(
            ['code' => 'cash'],
            ['name' => 'Cash', 'is_active' => true, 'display_order' => 1],
        );
        PaymentMethod::query()->firstOrCreate(
            ['code' => 'bkash'],
            ['name' => 'bKash', 'is_active' => true, 'display_order' => 2],
        );
    }

    private function adminUser(): User
    {
        Role::findOrCreate('admin');

        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function order(): Order
    {
        $order = Order::query()->create([
            'order_number' => 'PAY-'.uniqid(),
            'name' => 'Payment Customer',
            'phone' => '01710000120',
            'address' => 'Dhaka',
            'city' => 'Dhaka',
            'status' => 'new',
            'subtotal' => 1130,
            'delivery_charge' => 120,
            'charge' => 0,
            'discount' => 0,
            'total' => 1250,
            'cod_amount' => 1250,
            'due_amount' => 1250,
            'paid_amount' => 0,
            'payment_status' => 'unpaid',
            'payment_method' => 'cod',
            'placed_at' => now(),
            'placed_via' => Order::PLACED_VIA_ADMIN,
        ]);

        OrderProduct::query()->create([
            'order_id' => $order->id,
            'name' => 'Necklace',
            'quantity' => 1,
            'price' => 1130,
            'purchase_price' => 400,
            'unit_cost' => 400,
            'line_total' => 1130,
        ]);

        return $order;
    }
}
