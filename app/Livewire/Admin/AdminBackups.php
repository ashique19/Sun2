<?php

namespace App\Livewire\Admin;

use App\Services\Backup\DatabaseBackupRunner;
use App\Services\Backup\DatabaseDumperService;
use App\Services\Backup\DropboxBackupClient;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Title('Database Backups')]
#[Layout('components.layouts.admin')]
class AdminBackups extends Component
{
    public ?string $statusMessage = null;

    public ?string $error = null;

    /** @var list<array{name: string, path_lower: string, path_display: string, size: int, server_modified: string}> */
    public array $dropboxBackups = [];

    public ?string $dropboxListError = null;

    public bool $dropboxLoaded = false;

    public function runBackup(DatabaseBackupRunner $runner, DropboxBackupClient $dropbox): void
    {
        $this->error = null;
        $this->statusMessage = null;

        try {
            $result = $runner->run(uploadToDropbox: true);
            $sizeMb = number_format($result['size_bytes'] / 1048576, 2);
            $dbCount = count($result['databases']);

            if ($result['uploaded_to_dropbox']) {
                $prunedCount = count($result['dropbox_pruned']);
                $prunedNote = $prunedCount > 0 ? " Pruned {$prunedCount} older Dropbox file(s)." : '';
                $this->statusMessage = "Backed up {$dbCount} database(s) to {$result['filename']} ({$sizeMb} MB) and uploaded to Dropbox.{$prunedNote}";
                $this->refreshDropboxList($dropbox);
            } else {
                $this->statusMessage = "Backed up {$dbCount} database(s) locally to {$result['filename']} ({$sizeMb} MB). Dropbox credentials not set yet.";
            }
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function refreshDropboxList(DropboxBackupClient $dropbox): void
    {
        $this->dropboxListError = null;

        if (! $dropbox->isConfigured()) {
            $this->dropboxBackups = [];
            $this->dropboxLoaded = false;

            return;
        }

        try {
            $this->dropboxBackups = $dropbox->listBackups();
            $this->dropboxLoaded = true;
        } catch (Throwable $e) {
            $this->dropboxListError = $e->getMessage();
        }
    }

    public function deleteLocalBackup(string $filename, DatabaseDumperService $dumper): void
    {
        $this->error = null;
        $this->statusMessage = null;

        $safe = basename($filename);
        if ($safe !== $filename || ! str_ends_with($safe, '.sql.gz')) {
            $this->error = 'Invalid backup filename.';

            return;
        }

        $path = $dumper->backupDirectory().DIRECTORY_SEPARATOR.$safe;
        if (is_file($path) && @unlink($path)) {
            $this->statusMessage = "Deleted local backup {$safe}.";
        }
    }

    public function render(DatabaseDumperService $dumper, DropboxBackupClient $dropbox): View
    {
        return view('livewire.admin.admin-backups', [
            'localBackups' => $dumper->listLocalBackups(),
            'dropboxConfigured' => $dropbox->isConfigured(),
            'dropboxFolder' => $dropbox->folderPath(),
            'keepCount' => (int) config('backup.keep_count', 10),
            'localKeepCount' => (int) config('backup.local_keep_count', 2),
            'scheduleEnabled' => (bool) config('backup.enabled', false),
            'scheduleTime' => (string) config('backup.schedule_time', '03:00'),
        ]);
    }
}
