<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class DropboxBackupClient
{
    private const API_BASE = 'https://api.dropboxapi.com';

    private const CONTENT_BASE = 'https://content.dropboxapi.com';

    private ?string $cachedAccessToken = null;

    public function isConfigured(): bool
    {
        $hasRefresh = filled(config('backup.dropbox.app_key'))
            && filled(config('backup.dropbox.app_secret'))
            && filled(config('backup.dropbox.refresh_token'));

        return $hasRefresh || filled(config('backup.dropbox.access_token'));
    }

    public function folderPath(): string
    {
        $folder = '/'.trim((string) config('backup.dropbox.folder', '/db-backups'), '/');

        return $folder === '/' ? '' : $folder;
    }

    /**
     * Resolve a valid Dropbox OAuth2 access token (refreshing via refresh_token when configured).
     */
    public function resolveAccessToken(): string
    {
        if ($this->cachedAccessToken !== null) {
            return $this->cachedAccessToken;
        }

        $appKey = trim((string) config('backup.dropbox.app_key', ''));
        $appSecret = trim((string) config('backup.dropbox.app_secret', ''));
        $refreshToken = trim((string) config('backup.dropbox.refresh_token', ''));

        if ($appKey !== '' && $appSecret !== '' && $refreshToken !== '') {
            $response = Http::asForm()
                ->timeout(30)
                ->withBasicAuth($appKey, $appSecret)
                ->post(self::API_BASE.'/oauth2/token', [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $refreshToken,
                ]);

            if (! $response->successful()) {
                throw new RuntimeException('Dropbox OAuth token refresh failed (HTTP '.$response->status().'): '.$response->body());
            }

            $token = (string) $response->json('access_token', '');
            if ($token === '') {
                throw new RuntimeException('Dropbox OAuth response did not include an access_token.');
            }

            return $this->cachedAccessToken = $token;
        }

        $staticToken = trim((string) config('backup.dropbox.access_token', ''));
        if ($staticToken !== '') {
            return $this->cachedAccessToken = $staticToken;
        }

        throw new RuntimeException('Dropbox credentials are not configured. Set DROPBOX_APP_KEY, DROPBOX_APP_SECRET, and DROPBOX_REFRESH_TOKEN.');
    }

    /**
     * Upload a local backup file to Dropbox (single-shot for small files, chunked session for larger files).
     *
     * @return array{path_display: string, name: string, size: int}
     */
    public function uploadFile(string $localPath, string $remoteFilename): array
    {
        if (! is_file($localPath)) {
            throw new RuntimeException("Local backup file does not exist: {$localPath}");
        }

        $token = $this->resolveAccessToken();
        $remotePath = $this->folderPath().'/'.ltrim($remoteFilename, '/');
        $fileSize = (int) filesize($localPath);
        $chunkSize = max(1024 * 1024, (int) config('backup.dropbox.chunk_size_bytes', 8 * 1024 * 1024));

        if ($fileSize <= $chunkSize) {
            $contents = file_get_contents($localPath);
            if ($contents === false) {
                throw new RuntimeException("Unable to read backup file: {$localPath}");
            }

            $response = Http::timeout(120)
                ->withToken($token)
                ->withHeaders([
                    'Dropbox-API-Arg' => json_encode([
                        'path' => $remotePath,
                        'mode' => 'overwrite',
                        'autorename' => false,
                        'mute' => true,
                    ], JSON_THROW_ON_ERROR),
                ])
                ->withBody($contents, 'application/octet-stream')
                ->post(self::CONTENT_BASE.'/2/files/upload');

            if (! $response->successful()) {
                throw new RuntimeException('Dropbox upload failed (HTTP '.$response->status().'): '.$response->body());
            }

            return [
                'path_display' => (string) $response->json('path_display', $remotePath),
                'name' => (string) $response->json('name', $remoteFilename),
                'size' => (int) $response->json('size', $fileSize),
            ];
        }

        return $this->uploadChunked($token, $localPath, $remotePath, $remoteFilename, $fileSize, $chunkSize);
    }

    /**
     * List backup .sql.gz files in the Dropbox folder, sorted newest-first.
     *
     * @return list<array{name: string, path_lower: string, path_display: string, size: int, server_modified: string}>
     */
    public function listBackups(): array
    {
        $token = $this->resolveAccessToken();
        $folder = $this->folderPath();

        $response = Http::timeout(30)
            ->withToken($token)
            ->post(self::API_BASE.'/2/files/list_folder', [
                'path' => $folder,
                'recursive' => false,
                'include_deleted' => false,
            ]);

        if ($response->status() === 409 && str_contains($response->body(), 'not_found')) {
            return [];
        }

        if (! $response->successful()) {
            throw new RuntimeException('Dropbox list_folder failed (HTTP '.$response->status().'): '.$response->body());
        }

        $entries = (array) $response->json('entries', []);
        $hasMore = (bool) $response->json('has_more', false);
        $cursor = (string) $response->json('cursor', '');

        while ($hasMore && $cursor !== '') {
            $next = Http::timeout(30)
                ->withToken($token)
                ->post(self::API_BASE.'/2/files/list_folder/continue', [
                    'cursor' => $cursor,
                ]);

            if (! $next->successful()) {
                throw new RuntimeException('Dropbox list_folder/continue failed (HTTP '.$next->status().'): '.$next->body());
            }

            $entries = array_merge($entries, (array) $next->json('entries', []));
            $hasMore = (bool) $next->json('has_more', false);
            $cursor = (string) $next->json('cursor', '');
        }

        $prefix = preg_replace('/[^a-zA-Z0-9._-]+/', '-', (string) config('backup.filename_prefix', 'all-databases')) ?: 'all-databases';
        $backups = [];

        foreach ($entries as $entry) {
            if (($entry['.tag'] ?? null) !== 'file') {
                continue;
            }

            $name = (string) ($entry['name'] ?? '');
            if (! str_ends_with($name, '.sql.gz') || ! str_starts_with($name, $prefix.'_')) {
                continue;
            }

            $backups[] = [
                'name' => $name,
                'path_lower' => (string) ($entry['path_lower'] ?? ''),
                'path_display' => (string) ($entry['path_display'] ?? $folder.'/'.$name),
                'size' => (int) ($entry['size'] ?? 0),
                'server_modified' => (string) ($entry['server_modified'] ?? ''),
            ];
        }

        usort($backups, static fn (array $a, array $b): int => strcmp($b['server_modified'], $a['server_modified']) ?: strcmp($b['name'], $a['name']));

        return $backups;
    }

    /**
     * Delete Dropbox backups older than the newest $keep files.
     *
     * @return list<string> Deleted filenames
     */
    public function pruneOldBackups(int $keep = 10): array
    {
        $keep = max(1, $keep);
        $backups = $this->listBackups();
        $toDelete = array_slice($backups, $keep);

        if ($toDelete === []) {
            return [];
        }

        $token = $this->resolveAccessToken();
        $deleted = [];

        foreach ($toDelete as $item) {
            $path = $item['path_lower'] !== '' ? $item['path_lower'] : $item['path_display'];
            $response = Http::timeout(30)
                ->withToken($token)
                ->post(self::API_BASE.'/2/files/delete_v2', [
                    'path' => $path,
                ]);

            if (! $response->successful()) {
                throw new RuntimeException('Dropbox delete failed for '.$item['name'].' (HTTP '.$response->status().'): '.$response->body());
            }

            $deleted[] = $item['name'];
        }

        return $deleted;
    }

    /**
     * Stream a large file to Dropbox using upload sessions.
     *
     * @return array{path_display: string, name: string, size: int}
     */
    private function uploadChunked(
        string $token,
        string $localPath,
        string $remotePath,
        string $remoteFilename,
        int $fileSize,
        int $chunkSize,
    ): array {
        $handle = fopen($localPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open backup file for reading: {$localPath}");
        }

        try {
            $firstChunk = fread($handle, $chunkSize);
            if ($firstChunk === false || $firstChunk === '') {
                throw new RuntimeException("Failed reading first chunk of {$localPath}");
            }

            $startResponse = Http::timeout(120)
                ->withToken($token)
                ->withHeaders([
                    'Dropbox-API-Arg' => json_encode(['close' => false], JSON_THROW_ON_ERROR),
                ])
                ->withBody($firstChunk, 'application/octet-stream')
                ->post(self::CONTENT_BASE.'/2/files/upload_session/start');

            if (! $startResponse->successful()) {
                throw new RuntimeException('Dropbox upload_session/start failed (HTTP '.$startResponse->status().'): '.$startResponse->body());
            }

            $sessionId = (string) $startResponse->json('session_id', '');
            if ($sessionId === '') {
                throw new RuntimeException('Dropbox upload_session/start returned no session_id.');
            }

            $offset = strlen($firstChunk);

            while (! feof($handle)) {
                $chunk = fread($handle, $chunkSize);
                if ($chunk === false || $chunk === '') {
                    break;
                }

                $isLast = ($offset + strlen($chunk)) >= $fileSize || feof($handle);

                if (! $isLast) {
                    $appendResponse = Http::timeout(120)
                        ->withToken($token)
                        ->withHeaders([
                            'Dropbox-API-Arg' => json_encode([
                                'cursor' => [
                                    'session_id' => $sessionId,
                                    'offset' => $offset,
                                ],
                                'close' => false,
                            ], JSON_THROW_ON_ERROR),
                        ])
                        ->withBody($chunk, 'application/octet-stream')
                        ->post(self::CONTENT_BASE.'/2/files/upload_session/append_v2');

                    if (! $appendResponse->successful()) {
                        throw new RuntimeException('Dropbox upload_session/append_v2 failed (HTTP '.$appendResponse->status().'): '.$appendResponse->body());
                    }

                    $offset += strlen($chunk);

                    continue;
                }

                $finishResponse = Http::timeout(120)
                    ->withToken($token)
                    ->withHeaders([
                        'Dropbox-API-Arg' => json_encode([
                            'cursor' => [
                                'session_id' => $sessionId,
                                'offset' => $offset,
                            ],
                            'commit' => [
                                'path' => $remotePath,
                                'mode' => 'overwrite',
                                'autorename' => false,
                                'mute' => true,
                            ],
                        ], JSON_THROW_ON_ERROR),
                    ])
                    ->withBody($chunk, 'application/octet-stream')
                    ->post(self::CONTENT_BASE.'/2/files/upload_session/finish');

                if (! $finishResponse->successful()) {
                    throw new RuntimeException('Dropbox upload_session/finish failed (HTTP '.$finishResponse->status().'): '.$finishResponse->body());
                }

                return [
                    'path_display' => (string) $finishResponse->json('path_display', $remotePath),
                    'name' => (string) $finishResponse->json('name', $remoteFilename),
                    'size' => (int) $finishResponse->json('size', $fileSize),
                ];
            }

            // Edge case: exact multiple of chunkSize ended before finish.
            $finishResponse = Http::timeout(120)
                ->withToken($token)
                ->withHeaders([
                    'Dropbox-API-Arg' => json_encode([
                        'cursor' => [
                            'session_id' => $sessionId,
                            'offset' => $offset,
                        ],
                        'commit' => [
                            'path' => $remotePath,
                            'mode' => 'overwrite',
                            'autorename' => false,
                            'mute' => true,
                        ],
                    ], JSON_THROW_ON_ERROR),
                ])
                ->withBody('', 'application/octet-stream')
                ->post(self::CONTENT_BASE.'/2/files/upload_session/finish');

            if (! $finishResponse->successful()) {
                throw new RuntimeException('Dropbox upload_session/finish failed (HTTP '.$finishResponse->status().'): '.$finishResponse->body());
            }

            return [
                'path_display' => (string) $finishResponse->json('path_display', $remotePath),
                'name' => (string) $finishResponse->json('name', $remoteFilename),
                'size' => (int) $finishResponse->json('size', $fileSize),
            ];
        } finally {
            fclose($handle);
        }
    }
}
