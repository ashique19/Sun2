<?php

namespace App\Console\Commands;

use App\Models\AdminAttentionItem;
use App\Models\SocialPost;
use App\Services\Admin\AdminAttentionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class CleanupOrphanSocialVideosCommand extends Command
{
    public const ALERT_FINGERPRINT = 'orphan_video_cleanup_failed';

    public const ALERT_SOURCE = 'orphan_video_cleanup';

    protected $signature = 'social:cleanup-orphan-videos {--hours=24 : Delete temporary video files older than this many hours}';

    protected $description = 'Delete abandoned temporary social video uploads older than 24 hours to keep hosting light.';

    public function handle(AdminAttentionService $attention): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $cutoff = now()->subHours($hours)->getTimestamp();
        $dir = public_path('uploads/social-videos');

        $deletedFiles = 0;
        $failedFiles = [];

        try {
            if (File::isDirectory($dir)) {
                foreach (File::files($dir) as $file) {
                    if ($file->getMTime() <= $cutoff) {
                        $relative = 'uploads/social-videos/'.$file->getFilename();
                        if (@unlink($file->getPathname())) {
                            $deletedFiles++;
                            SocialPost::query()
                                ->where('video_path', $relative)
                                ->update(['video_path' => null]);
                        } else {
                            $failedFiles[] = $file->getFilename();
                        }
                    }
                }
            }

            // Also clear any DB rows pointing to already-missing local files older than the cutoff.
            $clearedRows = SocialPost::query()
                ->whereNotNull('video_path')
                ->where('updated_at', '<=', now()->subHours($hours))
                ->get()
                ->filter(fn (SocialPost $post): bool => ! is_file(public_path(ltrim((string) $post->video_path, '/'))))
                ->each(fn (SocialPost $post) => $post->forceFill(['video_path' => null])->save())
                ->count();
        } catch (Throwable $e) {
            $attention->recordSystemAlert(
                fingerprint: self::ALERT_FINGERPRINT,
                title: 'Orphan social video cleanup failed',
                description: $e->getMessage(),
                data: [
                    'source' => self::ALERT_SOURCE,
                    'exception' => $e::class,
                ],
            );

            $this->error('Orphan video cleanup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($failedFiles !== []) {
            $attention->recordSystemAlert(
                fingerprint: self::ALERT_FINGERPRINT,
                title: 'Orphan social video cleanup failed',
                description: 'Could not delete '.count($failedFiles).' temporary video file(s): '.implode(', ', array_slice($failedFiles, 0, 5)),
                data: [
                    'source' => self::ALERT_SOURCE,
                    'failed_count' => count($failedFiles),
                    'failed_files' => array_slice($failedFiles, 0, 10),
                ],
            );

            $this->warn('Failed to delete '.count($failedFiles).' orphan video file(s).');

            return self::FAILURE;
        }

        // Auto-resolve any previous cleanup failure alert once a run succeeds cleanly.
        AdminAttentionItem::query()
            ->where('issue_type', AdminAttentionItem::ISSUE_TYPE_SYSTEM_ALERT)
            ->where('is_resolved', false)
            ->get()
            ->filter(fn (AdminAttentionItem $item): bool => ($item->data['fingerprint'] ?? null) === self::ALERT_FINGERPRINT)
            ->each(fn (AdminAttentionItem $item) => $item->markAsResolved());

        $this->info("Cleaned up {$deletedFiles} orphan video file(s) and cleared {$clearedRows} stale record(s).");

        return self::SUCCESS;
    }
}
