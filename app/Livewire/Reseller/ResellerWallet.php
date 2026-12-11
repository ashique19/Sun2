<?php

namespace App\Livewire\Reseller;

use App\Models\ResellerWalletEntry;
use App\Services\Admin\AdminAttentionService;
use App\Support\ResellerAccess;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.reseller')]
class ResellerWallet extends Component
{
    use WithPagination;

    public string $payoutMethod = 'bKash';

    public string $payoutAccount = '';

    public string $payoutAmount = '';

    public ?string $payoutMessage = null;

    public function mount(): void
    {
        ResellerAccess::ensureReseller();
    }

    public function title(): string
    {
        return 'Account balance';
    }

    public function requestPayout(AdminAttentionService $attention): void
    {
        ResellerAccess::ensureReseller();

        $user = auth()->user();
        $balance = (float) $user->reseller_balance;

        $validated = $this->validate([
            'payoutMethod' => ['required', 'in:bKash,Nagad'],
            'payoutAccount' => ['required', 'string', 'max:30'],
            'payoutAmount' => ['required', 'numeric', 'min:1', 'max:'.max(1, $balance)],
        ]);

        $amount = round((float) $validated['payoutAmount'], 2);
        $account = trim($validated['payoutAccount']);
        $method = $validated['payoutMethod'];

        $attention->recordSystemAlert(
            fingerprint: 'reseller_payout:'.$user->id.':'.now()->format('Y-m-d'),
            title: "Reseller Payout Request: {$user->name} (৳ ".number_format($amount, 0).')',
            description: "{$method} {$account} · Requested ৳ ".number_format($amount, 0).' (Available balance: ৳ '.number_format($balance, 0).')',
            data: [
                'source' => 'reseller_payout_request',
                'reseller_id' => $user->id,
                'reseller_name' => $user->name,
                'method' => $method,
                'account' => $account,
                'amount' => $amount,
                'available_balance' => $balance,
            ],
        );

        $this->payoutMessage = 'Payout request for ৳ '.number_format($amount, 0)." via {$method} ({$account}) sent to admin.";
        $this->reset(['payoutAccount', 'payoutAmount']);
    }

    public function render()
    {
        $user = auth()->user();

        return view('livewire.reseller.reseller-wallet', [
            'balance' => (float) $user->reseller_balance,
            'entries' => ResellerWalletEntry::query()
                ->where('user_id', $user->id)
                ->latest('id')
                ->paginate(30),
        ]);
    }
}
