<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminBackups;
use App\Models\User;
use App\Services\Backup\DatabaseDumperService;
use App\Services\Backup\DropboxBackupClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DatabaseBackupDropboxTest extends TestCase
{
    use RefreshDatabase;

    private string $tempBackupDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempBackupDir = storage_path('framework/testing/backups-'.uniqid());
        File::ensureDirectoryExists($this->tempBackupDir);
        config()->set('backup.local_directory', $this->tempBackupDir);
        config()->set('backup.filename_prefix', 'all-databases');
        config()->set('backup.keep_count', 10);
        config()->set('backup.local_keep_count', 2);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempBackupDir);
        parent::tearDown();
    }

    private function adminUser(): User
    {
        Role::findOrCreate('admin');

        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    #[Test]
    public function dumper_creates_valid_gzipped_sql_archive(): void
    {
        $dumper = app(DatabaseDumperService::class);
        $result = $dumper->dumpAllToGzip();

        $this->assertFileExists($result['path']);
        $this->assertStringEndsWith('.sql.gz', $result['filename']);
        $this->assertGreaterThan(0, $result['size_bytes']);

        $raw = gzdecode((string) file_get_contents($result['path']));
        $this->assertIsString($raw);
        $this->assertStringContainsString('CREATE TABLE', $raw);
    }

    #[Test]
    public function dropbox_client_refreshes_token_uploads_and_prunes_older_than_ten_files(): void
    {
        config()->set('backup.dropbox.app_key', 'test-app-key');
        config()->set('backup.dropbox.app_secret', 'test-app-secret');
        config()->set('backup.dropbox.refresh_token', 'test-refresh-token');
        config()->set('backup.dropbox.folder', '/db-backups');

        // Build 12 backup entries + 1 unrelated file that must never be deleted.
        $entries = [];
        for ($i = 1; $i <= 12; $i++) {
            $day = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $name = "all-databases_2026-11-{$day}_03-00-00.sql.gz";
            $entries[] = [
                '.tag' => 'file',
                'name' => $name,
                'path_lower' => "/db-backups/{$name}",
                'path_display' => "/db-backups/{$name}",
                'size' => 102400,
                'server_modified' => "2026-11-{$day}T03:00:00Z",
            ];
        }
        $entries[] = [
            '.tag' => 'file',
            'name' => 'notes.txt',
            'path_lower' => '/db-backups/notes.txt',
            'path_display' => '/db-backups/notes.txt',
            'size' => 128,
            'server_modified' => '2025-01-01T00:00:00Z',
        ];

        $deletedPaths = [];

        Http::fake([
            'https://api.dropboxapi.com/oauth2/token' => Http::response([
                'access_token' => 'fresh-access-token',
                'expires_in' => 14400,
            ], 200),
            'https://content.dropboxapi.com/2/files/upload' => Http::response([
                'name' => 'all-databases_2026-11-12_03-00-00.sql.gz',
                'path_display' => '/db-backups/all-databases_2026-11-12_03-00-00.sql.gz',
                'size' => 2048,
            ], 200),
            'https://api.dropboxapi.com/2/files/list_folder' => Http::response([
                'entries' => $entries,
                'has_more' => false,
                'cursor' => '',
            ], 200),
            'https://api.dropboxapi.com/2/files/delete_v2' => function ($request) use (&$deletedPaths) {
                $deletedPaths[] = $request['path'];

                return Http::response(['metadata' => ['path_lower' => $request['path']]], 200);
            },
        ]);

        $this->artisan('db:backup')
            ->assertExitCode(0);

        $this->assertSame([
            '/db-backups/all-databases_2026-11-02_03-00-00.sql.gz',
            '/db-backups/all-databases_2026-11-01_03-00-00.sql.gz',
        ], $deletedPaths);
    }

    #[Test]
    public function admin_backups_page_runs_local_backup_and_serves_download(): void
    {
        config()->set('backup.dropbox.app_key', null);
        config()->set('backup.dropbox.app_secret', null);
        config()->set('backup.dropbox.refresh_token', null);
        config()->set('backup.dropbox.access_token', null);

        $admin = $this->adminUser();

        Livewire::actingAs($admin)
            ->test(AdminBackups::class)
            ->call('runBackup')
            ->assertHasNoErrors()
            ->assertSet('error', null)
            ->assertSee('Database Backups');

        $backups = app(DatabaseDumperService::class)->listLocalBackups();
        $this->assertCount(1, $backups);

        $this->actingAs($admin)
            ->get(route('admin.backups.download', ['filename' => $backups[0]['filename']]))
            ->assertOk();

        // Non-existent / invalid filename returns 404.
        $this->actingAs($admin)
            ->get(route('admin.backups.download', ['filename' => 'missing.txt']))
            ->assertNotFound();
    }

    #[Test]
    public function dropbox_client_handles_missing_folder_gracefully(): void
    {
        config()->set('backup.dropbox.access_token', 'static-token');
        config()->set('backup.dropbox.folder', '/db-backups');

        Http::fake([
            'https://api.dropboxapi.com/2/files/list_folder' => Http::response([
                'error_summary' => 'path/not_found/.',
            ], 409),
        ]);

        $this->assertSame([], app(DropboxBackupClient::class)->listBackups());
    }
}
