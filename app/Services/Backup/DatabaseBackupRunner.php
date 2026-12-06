<?php

namespace App\Services\Backup;

class DatabaseBackupRunner
{
    public function __construct(
        private readonly DatabaseDumperService $dumper,
        private readonly DropboxBackupClient $dropbox,
    ) {}

    /**
     * Dump all accessible databases into a single .sql.gz, upload to Dropbox, and prune old backups.
     *
     * @return array{
     *     filename: string,
     *     path: string,
     *     size_bytes: int,
     *     databases: list<string>,
     *     method: string,
     *     uploaded_to_dropbox: bool,
     *     dropbox_path: ?string,
     *     dropbox_pruned: list<string>,
     *     local_pruned: list<string>
     * }
     */
    public function run(bool $uploadToDropbox = true, ?int $keepDropbox = null, ?int $keepLocal = null): array
    {
        $keepDropbox ??= (int) config('backup.keep_count', 10);
        $keepLocal ??= (int) config('backup.local_keep_count', 2);

        $dump = $this->dumper->dumpAllToGzip();

        $uploaded = false;
        $dropboxPath = null;
        $dropboxPruned = [];

        if ($uploadToDropbox && $this->dropbox->isConfigured()) {
            $upload = $this->dropbox->uploadFile($dump['path'], $dump['filename']);
            $uploaded = true;
            $dropboxPath = $upload['path_display'];
            $dropboxPruned = $this->dropbox->pruneOldBackups($keepDropbox);
        }

        // Only prune local copies down to keepLocal if we uploaded (or if keepLocal >= 1).
        $effectiveLocalKeep = $uploaded ? $keepLocal : max(1, $keepLocal);
        $localPruned = $this->dumper->pruneLocalBackups($effectiveLocalKeep);

        return [
            'filename' => $dump['filename'],
            'path' => $dump['path'],
            'size_bytes' => $dump['size_bytes'],
            'databases' => $dump['databases'],
            'method' => $dump['method'],
            'uploaded_to_dropbox' => $uploaded,
            'dropbox_path' => $dropboxPath,
            'dropbox_pruned' => $dropboxPruned,
            'local_pruned' => $localPruned,
        ];
    }
}
