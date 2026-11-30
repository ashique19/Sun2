<?php

namespace Tests\Unit;

use App\Livewire\Forms\AdminOrderFormState;
use Carbon\Carbon;
use Livewire\Component;
use Tests\TestCase;

class AdminOrderFormStateTest extends TestCase
{
    private function createForm(): AdminOrderFormState
    {
        $dummyComponent = new class extends Component {};

        return new AdminOrderFormState($dummyComponent, 'form');
    }

    public function test_rules_returns_expected_structure(): void
    {
        $state = $this->createForm();
        $rules = $state->rules();

        $this->assertArrayHasKey('name', $rules);
        $this->assertArrayHasKey('phone', $rules);
        $this->assertArrayHasKey('address', $rules);
        $this->assertArrayHasKey('orderDate', $rules);
        $this->assertArrayHasKey('deliveryCharge', $rules);
    }

    public function test_normalize_customer_fields_extracts_bangladesh_mobile(): void
    {
        $state = $this->createForm();
        $state->name = '  Rahim  ';
        $state->phone = '+880 1712-345678';
        $state->address = ' Dhaka ';

        $state->normalizeCustomerFields();

        $this->assertSame('Rahim', $state->name);
        $this->assertSame('01712345678', $state->phone);
        $this->assertSame('Dhaka', $state->address);
    }

    public function test_apply_exchange_prefix(): void
    {
        $state = $this->createForm();

        $prefixed = $state->applyExchangePrefix('Dhanmondi, Dhaka', true);
        $this->assertSame('[EXCHANGE PARCEL] Dhanmondi, Dhaka', $prefixed);

        $stripped = $state->applyExchangePrefix('[EXCHANGE PARCEL] Dhanmondi, Dhaka', false);
        $this->assertSame('Dhanmondi, Dhaka', $stripped);
    }

    public function test_resolve_placed_at_for_past_date(): void
    {
        $state = $this->createForm();
        $date = Carbon::now('Asia/Dhaka')->subDays(2)->toDateString();

        $placedAt = $state->resolvePlacedAt($date);

        $this->assertSame('UTC', $placedAt->timezone->getName());
        $this->assertSame($date, $placedAt->timezone('Asia/Dhaka')->toDateString());
    }
}
