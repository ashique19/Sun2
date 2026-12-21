<?php

namespace App\Services\Admin;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ProductSeoBatchService
{
    public const SETTING_KEY = 'bulk_seo_job_state';

    public function __construct(
        private ProductSeoGenerator $generator,
    ) {}

    /**
     * @return array{
     *     running: bool,
     *     scope: string,
     *     selected_ids: list<int>,
     *     remaining_ids: list<int>,
     *     total: int,
     *     processed: int,
     *     updated: int,
     *     error: ?string,
     *     started_at: ?string,
     *     updated_at: ?string,
     *     finished_at: ?string
     * }
     */
    public function state(): array
    {
        $raw = Setting::query()->where('key', self::SETTING_KEY)->value('value');
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (! is_array($decoded)) {
            $decoded = [];
        }

        return [
            'running' => (bool) ($decoded['running'] ?? false),
            'scope' => (string) ($decoded['scope'] ?? 'missing'),
            'selected_ids' => array_values(array_map('intval', (array) ($decoded['selected_ids'] ?? []))),
            'remaining_ids' => array_values(array_map('intval', (array) ($decoded['remaining_ids'] ?? []))),
            'total' => (int) ($decoded['total'] ?? 0),
            'processed' => (int) ($decoded['processed'] ?? 0),
            'updated' => (int) ($decoded['updated'] ?? 0),
            'error' => isset($decoded['error']) && is_string($decoded['error']) && $decoded['error'] !== '' ? $decoded['error'] : null,
            'started_at' => isset($decoded['started_at']) && is_string($decoded['started_at']) ? $decoded['started_at'] : null,
            'updated_at' => isset($decoded['updated_at']) && is_string($decoded['updated_at']) ? $decoded['updated_at'] : null,
            'finished_at' => isset($decoded['finished_at']) && is_string($decoded['finished_at']) ? $decoded['finished_at'] : null,
        ];
    }

    /**
     * @param  list<int>  $selectedIds
     * @return array<string, mixed>
     */
    public function start(string $scope, array $selectedIds = []): array
    {
        $scope = $scope === 'selected' ? 'selected' : 'missing';
        $ids = $this->resolveIds($scope, $selectedIds);

        $state = [
            'running' => $ids !== [],
            'scope' => $scope,
            'selected_ids' => $scope === 'selected' ? $ids : [],
            'remaining_ids' => $ids,
            'total' => count($ids),
            'processed' => 0,
            'updated' => 0,
            'error' => $ids === [] ? 'No products match this scope.' : null,
            'started_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
            'finished_at' => $ids === [] ? now()->toIso8601String() : null,
        ];

        $this->saveState($state);

        return $state;
    }

    /**
     * @return array<string, mixed>
     */
    public function stop(): array
    {
        $state = $this->state();
        $state['running'] = false;
        $state['updated_at'] = now()->toIso8601String();
        $this->saveState($state);

        return $state;
    }

    /**
     * @return array<string, mixed>
     */
    public function processTick(int $limit = 5): array
    {
        $state = $this->state();
        if (! $state['running']) {
            return $state;
        }

        if (! $this->generator->isConfigured()) {
            $state['running'] = false;
            $state['error'] = 'Gemini API key is not configured (GEMINI_API_KEY).';
            $state['updated_at'] = now()->toIso8601String();
            $this->saveState($state);

            return $state;
        }

        $lock = Cache::lock('bulk_seo_cron_tick', 55);
        if (! $lock->get()) {
            return $state;
        }

        try {
            $state = $this->state();
            if (! $state['running']) {
                return $state;
            }

            $limit = max(1, min(20, $limit));
            $doneThisTick = 0;

            while ($doneThisTick < $limit) {
                // Re-read state so a user pressing Stop in the UI halts mid-tick.
                $state = $this->state();
                if (! $state['running']) {
                    return $state;
                }

                if ($state['remaining_ids'] === []) {
                    $state['running'] = false;
                    $state['finished_at'] = now()->toIso8601String();
                    $state['updated_at'] = now()->toIso8601String();
                    $this->saveState($state);

                    return $state;
                }

                $nextId = (int) array_shift($state['remaining_ids']);
                $product = Product::query()->with(['category:id,name', 'tags:id,name'])->find($nextId);

                if (! $product) {
                    $state['processed']++;
                    $state['updated_at'] = now()->toIso8601String();
                    $this->saveState($state);

                    continue;
                }

                try {
                    $generated = $this->generator->generate($product);
                } catch (Throwable $e) {
                    // Put the failed ID back at the front so resuming won't skip it.
                    array_unshift($state['remaining_ids'], $nextId);
                    $state['running'] = false;
                    $state['error'] = $e->getMessage();
                    $state['updated_at'] = now()->toIso8601String();
                    $this->saveState($state);

                    return $state;
                }

                $product->forceFill([
                    'meta_title' => $generated['meta_title'],
                    'meta_description' => $generated['meta_description'],
                ])->save();

                $state['processed']++;
                $state['updated']++;
                $state['updated_at'] = now()->toIso8601String();
                if ($state['remaining_ids'] === []) {
                    $state['running'] = false;
                    $state['finished_at'] = now()->toIso8601String();
                }
                $this->saveState($state);

                $doneThisTick++;
            }

            return $this->state();
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<int>  $selectedIds
     * @return list<int>
     */
    public function resolveIds(string $scope, array $selectedIds = []): array
    {
        if ($scope === 'selected') {
            return array_values(array_unique(array_filter(
                array_map('intval', $selectedIds),
                static fn (int $id): bool => $id > 0
            )));
        }

        return Product::query()
            ->where(function ($q): void {
                $q->whereNull('meta_title')
                    ->orWhere('meta_title', '')
                    ->orWhereNull('meta_description')
                    ->orWhere('meta_description', '');
            })
            ->orderByDesc('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function saveState(array $state): void
    {
        Setting::query()->updateOrCreate(
            ['key' => self::SETTING_KEY],
            [
                'value' => json_encode($state, JSON_UNESCAPED_UNICODE),
                'group' => 'general',
            ],
        );
    }
}
