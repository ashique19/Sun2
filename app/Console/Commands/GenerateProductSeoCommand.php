<?php

namespace App\Console\Commands;

use App\Services\Admin\ProductSeoBatchService;
use Illuminate\Console\Command;

class GenerateProductSeoCommand extends Command
{
    protected $signature = 'products:generate-seo {--limit=5 : Max products to process per cron tick}';

    protected $description = 'Process queued product SEO generation via Gemini when the background batch is active.';

    public function handle(ProductSeoBatchService $batch): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $state = $batch->processTick($limit);

        if ($state['error'] !== null) {
            $this->warn('SEO batch stopped with error: '.$state['error']);
        }

        return self::SUCCESS;
    }
}
