<?php

namespace App\Livewire;

use App\Services\Admin\AdminAttentionService;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('রিসেলার প্রোগ্রাম — সুন্দরিতমা')]
#[Layout('components.layouts.app')]
class ResellerProgramPage extends Component
{
    public string $name = '';

    public string $phone = '';

    public string $password = '';

    public string $page_name = '';

    public string $city = '';

    public string $note = '';

    public bool $submitted = false;

    public function submit(AdminAttentionService $attention): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'page_name' => ['nullable', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $phone = trim($validated['phone']);
        $name = trim($validated['name']);
        $password = (string) ($validated['password'] ?? '');
        $page = trim((string) ($validated['page_name'] ?? ''));
        $city = trim((string) ($validated['city'] ?? ''));
        $note = trim((string) ($validated['note'] ?? ''));

        $attention->recordSystemAlert(
            fingerprint: 'reseller_app:'.sha1(strtolower($phone)),
            title: 'New Reseller Application: '.$name,
            description: trim($phone.($page !== '' ? ' · Page: '.$page : '').($city !== '' ? ' · '.$city : '').($note !== '' ? ' — '.$note : '')),
            data: [
                'source' => 'reseller_application',
                'name' => $name,
                'phone' => $phone,
                'password_hash' => $password !== '' ? Hash::make($password) : null,
                'page_name' => $page ?: null,
                'city' => $city ?: null,
                'note' => $note ?: null,
            ],
        );

        $this->submitted = true;
        $this->reset(['name', 'phone', 'password', 'page_name', 'city', 'note']);
    }

    public function render()
    {
        return view('livewire.reseller-program-page');
    }
}
