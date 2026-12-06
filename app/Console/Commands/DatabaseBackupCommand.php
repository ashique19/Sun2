<?php

namespace App\Console\Commands;

use App\Services\Backup\DatabaseBackupRunner;
use Illuminate\Console\Command;
use Throwable;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'db:backup
        {--local-only : Create the gzipped SQL dump locally without uploading to Dropbox}
        {--keep= : Override how many newest backups to keep in Dropbox (defaults to config backup.keep_count)}';

    protected $description = 'Dump all accessible databases into a single .sql.gz, upload to Dropbox, and prune backups older than the retention count.';

    public function handle(DatabaseBackupRunner $runner): int
    {
        $uploadToDropbox = ! (bool) $this->option('local-only');
        $keepOption = $this->option('keep');
        $keepDropbox = is_numeric($keepOption) ? max(1, (int) $keepOption) : null;

        try {
            $result = $runner->run(
                uploadToDropbox: $uploadToDropbox,
                keepDropbox: $keepDropbox,
            );
        } catch (Throwable $e) {
            $this->error('Database backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $sizeMb = number_format($result['size_bytes'] / 1048576, 2);
        $dbList = implode(', ', $result['databases']);
        $this->info("Created {$result['filename']} ({$sizeMb} MB via {$result['method']}) for databases: {$dbList}");

        if ($result['uploaded_to_dropbox']) {
            $this->info('Uploaded to Dropbox: '.$result['dropbox_path']);
            $prunedCount = count($result['dropbox_pruned']);
            if ($prunedCount > 0) {
                $this->info("Pruned {$prunedCount} older Dropbox backup(s): ".implode(', ', $result['dropbox_pruned']));
            }
        } elseif ($uploadToDropbox) {
            $this->warn('Dropbox is not configured; backup saved locally only at '.$result['path']);
        }

        return self::SUCCESS;
    }
}
