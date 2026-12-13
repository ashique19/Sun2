<?php

namespace App\Livewire\Admin;

use App\Models\AdminAttentionItem;
use App\Models\Order;
use App\Models\ResellerWalletEntry;
use App\Models\User;
use App\Services\Admin\AdminAttentionService;
use App\Support\AdminAccess;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Spatie\Permission\Models\Role;

#[Title('Resellers')]
#[Layout('components.layouts.admin')]
class AdminResellers extends Component
{
    #[Url]
    public string $tab = 'pending';

    #[Url]
    public string $search = '';

    public ?int $selectedResellerId = null;

    public ?int $selectedApplicationId = null;

    #[Url]
    public string $detailTab = 'active_orders';

    public ?string $statusMessage = null;

    public ?string $approvalWhatsappUrl = null;

    public function mount(?int $reseller = null): void
    {
        AdminAccess::ensureStaffAdmin();
        Role::findOrCreate('reseller');

        if (! in_array($this->tab, ['pending', 'active', 'suspended'], true)) {
            $this->tab = 'pending';
        }

        if (! in_array($this->detailTab, ['active_orders', 'order_history', 'withdraw_history'], true)) {
            $this->detailTab = 'active_orders';
        }

        if ($reseller !== null) {
            $this->selectedResellerId = $reseller;
        }
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, ['pending', 'active', 'suspended'], true)) {
            return;
        }

        $this->tab = $tab;
        $this->selectedResellerId = null;
        $this->selectedApplicationId = null;
        $this->detailTab = 'active_orders';
    }

    public function selectReseller(int $userId): void
    {
        $this->selectedApplicationId = null;
        $this->selectedResellerId = $userId;
        $this->detailTab = 'active_orders';
    }

    public function selectApplication(int $itemId): void
    {
        $this->selectedResellerId = null;
        $this->selectedApplicationId = $itemId;
    }

    public function closeDetail(): void
    {
        $this->selectedResellerId = null;
        $this->selectedApplicationId = null;
    }

    public function setDetailTab(string $tab): void
    {
        if (in_array($tab, ['active_orders', 'order_history', 'withdraw_history'], true)) {
            $this->detailTab = $tab;
        }
    }

    public function approveApplication(int $itemId): void
    {
        AdminAccess::ensureStaffAdmin();

        $item = AdminAttentionItem::query()->findOrFail($itemId);
        $data = is_array($item->data) ? $item->data : [];

        if (($data['source'] ?? null) !== 'reseller_application') {
            return;
        }

        $name = trim((string) ($data['name'] ?? 'Reseller'));
        $phone = trim((string) ($data['phone'] ?? ''));
        $passwordHash = is_string($data['password_hash'] ?? null) && trim($data['password_hash']) !== ''
            ? trim($data['password_hash'])
            : null;
        $digits = preg_replace('/\D+/', '', $phone) ?: (string) $item->id;

        Role::findOrCreate('reseller');

        $user = $phone !== ''
            ? (User::findByLoginIdentifier($phone) ?? User::query()->where('phone', $phone)->first())
            : null;

        $tempPassword = null;

        if ($user) {
            $updates = ['is_active' => true];
            if (! $user->password && $passwordHash !== null) {
                $updates['password'] = $passwordHash;
            }
            $user->forceFill($updates)->save();
            $user->assignRole('reseller');
            $this->statusMessage = "Reseller role enabled for existing account {$user->name} ({$user->phone}).";
        } else {
            $baseEmail = "reseller-{$digits}@sundoritoma.com";
            $email = User::query()->where('email', $baseEmail)->exists()
                ? "reseller-{$digits}-{$item->id}@sundoritoma.com"
                : $baseEmail;

            if ($passwordHash !== null) {
                $finalPasswordHash = $passwordHash;
            } else {
                $tempPassword = Str::password(10, true, true, false);
                $finalPasswordHash = Hash::make($tempPassword);
            }

            $user = User::create([
                'name' => $name !== '' ? $name : 'Reseller',
                'email' => $email,
                'phone' => $phone !== '' ? $phone : null,
                'password' => $finalPasswordHash,
                'is_active' => true,
            ]);
            $user->assignRole('reseller');

            $this->statusMessage = $tempPassword !== null
                ? "Reseller account created for {$user->name} ({$phone}). Login with phone: {$phone} | Temp password: {$tempPassword}"
                : "Reseller account created for {$user->name} ({$phone}). They can log in with their phone & chosen password.";
        }

        $waNumber = str_starts_with($digits, '88') ? $digits : ($digits !== '' ? '88'.ltrim($digits, '0') : '');
        if ($waNumber !== '' && $phone !== '') {
            $loginUrl = route('login');
            $passwordLine = $tempPassword !== null
                ? "পাসওয়ার্ড: {$tempPassword}"
                : 'পাসওয়ার্ড: আপনার আবেদন করার সময় সেট করা পাসওয়ার্ড (অথবা আগের একাউন্টের পাসওয়ার্ড)';

            $waText = "অভিনন্দন {$user->name}! সুন্দরিতমা রিসেলার একাউন্ট অ্যাক্টিভ হয়েছে।\n"
                ."লগইন লিংক: {$loginUrl}\n"
                ."ফোন নাম্বার: {$phone}\n"
                .$passwordLine;

            $this->approvalWhatsappUrl = 'https://wa.me/'.$waNumber.'?text='.rawurlencode($waText);
        } else {
            $this->approvalWhatsappUrl = null;
        }

        if ($item->resolved_at === null) {
            app(AdminAttentionService::class)->markAsResolved($item, "Approved reseller: {$user->name} ({$phone})");
        }

        $this->selectedApplicationId = null;
    }

    public function rejectApplication(int $itemId): void
    {
        AdminAccess::ensureStaffAdmin();

        $item = AdminAttentionItem::query()->findOrFail($itemId);
        if ($item->resolved_at === null) {
            app(AdminAttentionService::class)->markAsResolved($item, 'Rejected reseller application');
        }
        $this->selectedApplicationId = null;
        $this->statusMessage = 'Reseller application dismissed.';
    }

    public function sendLoginCredentials(int $userId): void
    {
        AdminAccess::ensureStaffAdmin();

        $user = User::query()->findOrFail($userId);
        $phone = trim((string) ($user->phone ?? ''));
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '' || $phone === '') {
            $this->approvalWhatsappUrl = null;
            $this->statusMessage = "No phone number found for {$user->name}.";

            return;
        }

        $tempPassword = Str::password(10, true, true, false);
        $user->update([
            'password' => Hash::make($tempPassword),
        ]);

        $waNumber = str_starts_with($digits, '88') ? $digits : '88'.ltrim($digits, '0');
        $loginUrl = route('login');
        $waText = "আসসালামু আলাইকুম {$user->name}! আপনার সুন্দরিতমা রিসেলার একাউন্টের লগইন তথ্য:\n"
            ."লগইন লিংক: {$loginUrl}\n"
            ."ফোন নাম্বার: {$phone}\n"
            ."পাসওয়ার্ড: {$tempPassword}";

        $url = 'https://wa.me/'.$waNumber.'?text='.rawurlencode($waText);
        $this->approvalWhatsappUrl = $url;
        $this->statusMessage = "New temporary password generated for {$user->name} ({$phone}): {$tempPassword}";
        $this->dispatch('open-whatsapp', url: $url);
    }

    public function deleteApplication(int $itemId): void
    {
        AdminAccess::ensureStaffAdmin();

        $item = AdminAttentionItem::query()->findOrFail($itemId);
        $data = is_array($item->data) ? $item->data : [];

        if (($data['source'] ?? null) !== 'reseller_application') {
            return;
        }

        $item->delete();
        $this->selectedApplicationId = null;
        $this->approvalWhatsappUrl = null;
        $this->statusMessage = 'Reseller application deleted.';
    }

    public function toggleResellerStatus(int $userId): void
    {
        AdminAccess::ensureStaffAdmin();

        $user = User::role('reseller')->findOrFail($userId);
        $user->forceFill(['is_active' => ! $user->is_active])->save();

        $this->statusMessage = $user->is_active
            ? "{$user->name} has been reactivated."
            : "{$user->name} has been suspended.";
    }

    public function render()
    {
        $pendingApplications = AdminAttentionItem::unresolved()
            ->byIssueType(AdminAttentionItem::ISSUE_TYPE_SYSTEM_ALERT)
            ->latest('id')
            ->get()
            ->filter(fn (AdminAttentionItem $item): bool => is_array($item->data) && ($item->data['source'] ?? null) === 'reseller_application')
            ->values();

        $activeCount = User::role('reseller')->where('is_active', true)->count();
        $suspendedCount = User::role('reseller')->where('is_active', false)->count();

        $resellers = collect();
        if (in_array($this->tab, ['active', 'suspended'], true)) {
            $query = User::role('reseller')
                ->where('is_active', $this->tab === 'active')
                ->withCount([
                    'resellerOrders as total_orders_count',
                    'resellerOrders as active_orders_count' => fn ($q) => $q->whereNotIn('status', ['delivered', 'cancelled', 'returned']),
                ]);

            $term = trim($this->search);
            if ($term !== '') {
                $query->where(function ($q) use ($term): void {
                    $q->where('name', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%");
                });
            }

            $resellers = $query->latest('id')->get();
        }

        $walletBalances = [];
        foreach ($resellers as $reseller) {
            $walletBalances[$reseller->id] = (float) (ResellerWalletEntry::query()
                ->where('user_id', $reseller->id)
                ->latest('id')
                ->value('balance_after') ?? 0);
        }

        $selectedReseller = null;
        $selectedBalance = 0.0;
        $activeOrders = collect();
        $orderHistory = collect();
        $withdrawHistory = collect();
        $pendingPayoutRequests = collect();

        if ($this->selectedResellerId !== null) {
            $selectedReseller = User::role('reseller')->find($this->selectedResellerId);

            if ($selectedReseller) {
                $selectedBalance = (float) (ResellerWalletEntry::query()
                    ->where('user_id', $selectedReseller->id)
                    ->latest('id')
                    ->value('balance_after') ?? 0);

                $activeOrders = Order::query()
                    ->where('reseller_id', $selectedReseller->id)
                    ->whereNotIn('status', ['delivered', 'cancelled', 'returned'])
                    ->latest('id')
                    ->limit(50)
                    ->get();

                $orderHistory = Order::query()
                    ->where('reseller_id', $selectedReseller->id)
                    ->latest('id')
                    ->limit(50)
                    ->get();

                $withdrawHistory = ResellerWalletEntry::query()
                    ->where('user_id', $selectedReseller->id)
                    ->where('type', 'payout')
                    ->latest('id')
                    ->limit(50)
                    ->get();

                $pendingPayoutRequests = AdminAttentionItem::unresolved()
                    ->byIssueType(AdminAttentionItem::ISSUE_TYPE_SYSTEM_ALERT)
                    ->latest('id')
                    ->get()
                    ->filter(fn (AdminAttentionItem $item): bool => is_array($item->data)
                        && ($item->data['source'] ?? null) === 'reseller_payout_request'
                        && (int) ($item->data['user_id'] ?? 0) === (int) $selectedReseller->id)
                    ->values();
            }
        }

        $selectedApplication = null;
        $selectedApplicationExistingUser = null;
        if ($this->selectedApplicationId !== null) {
            $selectedApplication = $pendingApplications->firstWhere('id', $this->selectedApplicationId);
            if ($selectedApplication) {
                $appPhone = trim((string) (($selectedApplication->data ?? [])['phone'] ?? ''));
                if ($appPhone !== '') {
                    $selectedApplicationExistingUser = User::query()->where('phone', $appPhone)->first();
                }
            }
        }

        return view('livewire.admin.admin-resellers', [
            'pendingApplications' => $pendingApplications,
            'pendingCount' => $pendingApplications->count(),
            'activeCount' => $activeCount,
            'suspendedCount' => $suspendedCount,
            'resellers' => $resellers,
            'walletBalances' => $walletBalances,
            'selectedReseller' => $selectedReseller,
            'selectedBalance' => $selectedBalance,
            'selectedApplication' => $selectedApplication,
            'selectedApplicationExistingUser' => $selectedApplicationExistingUser,
            'activeOrders' => $activeOrders,
            'orderHistory' => $orderHistory,
            'withdrawHistory' => $withdrawHistory,
            'pendingPayoutRequests' => $pendingPayoutRequests,
        ]);
    }
}
