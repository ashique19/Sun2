<?php

namespace App\Livewire\Admin;

use App\Models\ImageHashRun;
use App\Services\Admin\ProductImageHashRebuildService;
use App\Services\Admin\ProductImageMatchIndex;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Image Hashes')]
#[Layout('components.layouts.admin')]
class AdminProductImageHashes extends Component
{
    public ?int $activeRunId = null;

    public bool $forceRehash = false;

    public bool $rebuildModalOpen = false;

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(ProductImageHashRebuildService $hashes): void
    {
        $this->activeRunId = $hashes->activeRun()?->id;
    }

    public function dismissStatusMessage(): void
    {
        $this->statusMessage = null;
    }

    public function dismissErrorMessage(): void
    {
        $this->errorMessage = null;
    }

    public function openRebuildModal(ProductImageHashRebuildService $hashes): void
    {
        if ($hashes->activeRun()) {
            return;
        }

        $this->forceRehash = false;

        $this->rebuildModalOpen = true;
    }

    public function closeRebuildModal(): void
    {
        $this->rebuildModalOpen = false;
    }

    public function confirmRebuild(ProductImageHashRebuildService $hashes): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;

        if ($hashes->activeRun()) {
            $this->rebuildModalOpen = false;
            $this->errorMessage = 'A rebuild is already in progress. Keep this tab open until it finishes.';

            return;
        }

        $run = $hashes->start(
            trigger: 'admin',
            user: auth()->user(),
            force: $this->forceRehash,
            supersede: true,
        );

        $this->activeRunId = $run->id;
        $this->rebuildModalOpen = false;

        if ((int) $run->progress_total === 0) {
            $hashes->processChunk($run->fresh());
            $this->syncRunFeedback($run->fresh(), $hashes);
            $this->activeRunId = $hashes->activeRun()?->id;

            return;
        }

        $this->tickRebuild($hashes);
    }

    /**
     * One-click backfill of whatever is missing (no re-hash), driven by this page's poll.
     */
    public function buildMatchIndex(ProductImageHashRebuildService $hashes): void
    {
        $this->forceRehash = false;
        $this->confirmRebuild($hashes);
    }

    public function startRebuild(ProductImageHashRebuildService $hashes): void
    {
        $this->openRebuildModal($hashes);
    }

    public function cancelActiveRun(ProductImageHashRebuildService $hashes): void
    {
        $active = $hashes->activeRun();
        if ($active) {
            $active->update([
                'status' => 'failed',
                'phase' => 'failed',
                'message' => 'Cancelled by admin',
                'error' => 'Cancelled by admin',
                'finished_at' => now(),
            ]);
        }

        try {
            Cache::lock('image-hash-rebuild-tick')->forceRelease();
        } catch (\Throwable) {
        }

        $this->activeRunId = null;
        $this->statusMessage = 'Active rebuild cancelled. You can start a fresh run now.';
        $this->errorMessage = null;
    }

    public function tickRebuild(ProductImageHashRebuildService $hashes): void
    {
        if (! $this->activeRunId) {
            $this->activeRunId = $hashes->activeRun()?->id;

            return;
        }

        $run = ImageHashRun::query()->find($this->activeRunId);

        if (! $run || ! $run->isActive()) {
            if ($run) {
                $this->syncRunFeedback($run, $hashes);
            }

            $this->activeRunId = $hashes->activeRun()?->id;

            return;
        }

        if ($hashes->processChunk($run)) {
            $this->syncRunFeedback($run->fresh(), $hashes);
            $this->activeRunId = $hashes->activeRun()?->id;
        }
    }

    private function syncRunFeedback(ImageHashRun $run, ProductImageHashRebuildService $hashes): void
    {
        if ($run->status === 'completed') {
            $remaining = $hashes->coverage()['needs_screenshot_backfill'];

            if ((int) $run->hashed_ok === 0 && (int) $run->failed > 0) {
                $this->errorMessage = sprintf(
                    'Rebuild finished but no images were updated (%s failed). Product images may be unreachable from the server — check CDN URLs or run php artisan products:index-image-hashes via SSH.',
                    number_format($run->failed),
                );
                $this->statusMessage = null;

                return;
            }

            if ($remaining > 0 && ! $run->force) {
                $this->errorMessage = sprintf(
                    '%s image(s) could not be read (missing file or unreachable URL) and were skipped. Inbox matching works without them; re-upload those product photos to include them.',
                    number_format($remaining),
                );
                $this->statusMessage = null;

                return;
            }

            $this->statusMessage = $run->message ?: 'Rebuild finished.';
            $this->errorMessage = null;

            return;
        }

        if ($run->status === 'failed') {
            $this->errorMessage = $run->error ?: $run->message ?: 'Rebuild failed.';
            $this->statusMessage = null;
        }
    }

    public function render(ProductImageHashRebuildService $hashes)
    {
        $latest = $hashes->latestRun();
        $active = $hashes->activeRun();

        if ($active) {
            $this->activeRunId = $active->id;
        }

        return view('livewire.admin.admin-product-image-hashes', [
            'coverage' => $hashes->coverage(),
            'matchHealth' => app(ProductImageMatchIndex::class)->health(),
            'tickBudgetSeconds' => ProductImageHashRebuildService::tickBudgetSeconds(),
            'latest' => $latest,
            'active' => $active,
            'recentRuns' => ImageHashRun::query()
                ->with('triggeredBy:id,name')
                ->latest('id')
                ->limit(15)
                ->get(),
            'rebuildUrlHint' => url('/internal/product-image-hashes/rebuild?token=YOUR_TOKEN'),
            'tokenConfigured' => filled(config('products.image_hash_rebuild_token')),
            'gdAvailable' => extension_loaded('gd'),
        ]);
    }
}
