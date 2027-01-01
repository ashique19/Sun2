<?php

namespace App\Livewire\Admin\Inbox;

use App\Services\Admin\InboxCustomerInvoiceImageService;
use App\Support\AdminAccess;
use Livewire\Component;

class InvoicePreviewModal extends Component
{
    public int $orderId = 0;

    public string $orderNumber = '';

    public string $previewPath = '';

    public function mount(
        int $orderId = 0,
        string $orderNumber = '',
        string $previewPath = '',
    ): void {
        AdminAccess::ensureStaffAdmin();

        $this->orderId = $orderId;
        $this->orderNumber = $orderNumber;
        $this->previewPath = $previewPath;
    }

    public function close(): void
    {
        $this->dispatch('inbox-invoice-preview-closed');
    }

    public function send(): void
    {
        $this->dispatch('inbox-invoice-preview-send');
    }

    public function render()
    {
        $previewUrl = $this->previewPath !== ''
            ? app(InboxCustomerInvoiceImageService::class)->publicUrl($this->previewPath)
            : null;

        return view('livewire.admin.inbox.invoice-preview-modal', [
            'previewUrl' => $previewUrl,
        ]);
    }
}
