<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\Admin\ProductDescriptionGenerator;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class BackfillProductSeoCommand extends Command
{
    protected $signature = 'products:backfill-seo
        {--limit=50 : Maximum number of products to process in this batch}
        {--only-in-stock : Only process published products that are currently in stock}
        {--force : Overwrite existing meta_title, meta_description, and descriptions}
        {--delay-ms=400 : Delay between Gemini API requests in milliseconds}
        {--dry-run : Show how many products need SEO backfill without calling Gemini}';

    protected $description = 'Batch-generate Bangla + English meta_title, meta_description, and missing descriptions via Gemini.';

    public function handle(ProductDescriptionGenerator $generator): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $onlyInStock = (bool) $this->option('only-in-stock');
        $force = (bool) $this->option('force');
        $delayMs = max(0, (int) $this->option('delay-ms'));
        $dryRun = (bool) $this->option('dry-run');

        $query = Product::query()
            ->published()
            ->with(['category:id,name', 'images'])
            ->when($onlyInStock, fn (Builder $q) => $q->where('stock_quantity', '>', 0))
            ->when(! $force, function (Builder $q): void {
                $q->where(function (Builder $missing): void {
                    $missing->whereNull('meta_title')->orWhere('meta_title', '')
                        ->orWhereNull('meta_description')->orWhere('meta_description', '')
                        ->orWhereNull('description')->orWhere('description', '')
                        ->orWhereNull('description_bn')->orWhere('description_bn', '');
                });
            })
            ->orderByDesc('stock_quantity')
            ->orderBy('id');

        $totalNeeding = (clone $query)->count();

        if ($totalNeeding === 0) {
            $this->info('All matching published products already have complete SEO metadata and descriptions.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("Dry run: {$totalNeeding} published product(s) need SEO backfill (batch limit: {$limit}).");

            return self::SUCCESS;
        }

        $products = $query->limit($limit)->get();
        $updated = 0;
        $failed = 0;

        foreach ($products as $index => $product) {
            $needsDesc = $force
                || trim((string) ($product->description ?? '')) === ''
                || trim((string) ($product->description_bn ?? '')) === '';

            try {
                $seo = $generator->generateSeoBundle($product, includeDescriptions: $needsDesc);

                $changes = [];
                if (($force || trim((string) ($product->meta_title ?? '')) === '') && $seo['meta_title'] !== '') {
                    $changes['meta_title'] = $seo['meta_title'];
                }
                if (($force || trim((string) ($product->meta_description ?? '')) === '') && $seo['meta_description'] !== '') {
                    $changes['meta_description'] = $seo['meta_description'];
                }
                if ($needsDesc && ($force || trim((string) ($product->description ?? '')) === '') && $seo['description'] !== '') {
                    $changes['description'] = $seo['description'];
                }
                if ($needsDesc && ($force || trim((string) ($product->description_bn ?? '')) === '') && $seo['description_bn'] !== '') {
                    $changes['description_bn'] = $seo['description_bn'];
                }

                if ($changes !== []) {
                    $product->forceFill($changes)->save();
                    $updated++;
                    $this->line("  [OK] #{$product->id} {$product->name} (".implode(', ', array_keys($changes)).')');
                }
            } catch (Throwable $e) {
                $failed++;
                $this->warn("  [FAIL] #{$product->id} {$product->name}: {$e->getMessage()}");
            }

            if ($delayMs > 0 && $index + 1 < $products->count()) {
                usleep($delayMs * 1000);
            }
        }

        $remaining = max(0, $totalNeeding - $products->count());
        $this->info("Done. Updated: {$updated}, Failed: {$failed}, Remaining: {$remaining}.");

        return $failed > 0 && $updated === 0 ? self::FAILURE : self::SUCCESS;
    }
}
