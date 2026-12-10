<?php

namespace App\Console\Commands;

use App\Models\SocialPost;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CleanupOrphanSocialVideosCommand extends Command
{
    protected $signature = 'social:cleanup-orphan-videos {--hours=24 : Delete temporary video files older than this many hours}';

    protected $description = 'Delete abandoned temporary social video uploads older than 24 hours to keep hosting light.';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $cutoff = now()->subHours($hours)->getTimestamp();
        $dir = public_path('uploads/social-videos');

        $deletedFiles = 0;
        if (File::isDirectory($dir)) {
            foreach (File::files($dir) as $file) {
                if ($file->getMTime() <= $cutoff) {
                    $relative = 'uploads/social-videos/'.$file->getFilename();
                    if (@unlink($file->getPathname())) {
                        $deletedFiles++;
                        SocialPost::query()
                            ->where('video_path', $relative)
                            ->update(['video_path' => null]);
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

        $this->info("Cleaned up {$deletedFiles} orphan video file(s) and cleared {$clearedRows} stale record(s).");

        return self::SUCCESS;
    }
}
