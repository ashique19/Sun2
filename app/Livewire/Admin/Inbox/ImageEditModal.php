<?php

namespace App\Livewire\Admin\Inbox;

use App\Support\AdminAccess;
use Livewire\Component;

class ImageEditModal extends Component
{
    public string $imageEditSrc = '';

    public string $imageEditMode = 'send';

    public string $parentWireId = '';

    public function mount(
        string $imageEditSrc = '',
        string $imageEditMode = 'send',
        string $parentWireId = '',
    ): void {
        AdminAccess::ensureStaffAdmin();

        $this->imageEditSrc = $imageEditSrc;
        $this->imageEditMode = $imageEditMode;
        $this->parentWireId = $parentWireId;
    }

    public function close(): void
    {
        $this->dispatch('inbox-image-edit-closed', mode: $this->imageEditMode);
    }

    public function render()
    {
        return view('livewire.admin.inbox.image-edit-modal');
    }
}
