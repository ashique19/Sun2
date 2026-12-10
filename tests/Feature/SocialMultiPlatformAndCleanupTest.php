<?php

namespace Tests\Feature;

use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use App\Services\Social\MetaGraphSocialPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SocialMultiPlatformAndCleanupTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function publishes_to_telegram_threads_and_youtube_shorts(): void
    {
        config([
            'app.url' => 'https://sundoritoma.com',
            'services.telegram.bot_token' => 'tg-token',
            'services.telegram.channel_id' => '@sundoritoma',
            'services.threads.access_token' => 'th-token',
            'services.threads.user_id' => 'th-user-1',
            'services.youtube.access_token' => 'yt-token',
        ]);

        $relativePath = 'uploads/social-videos/test_yt_'.uniqid().'.mp4';
        $absolutePath = public_path($relativePath);
        File::ensureDirectoryExists(dirname($absolutePath));
        file_put_contents($absolutePath, 'fake-mp4-video');

        $post = SocialPost::query()->create([
            'body' => 'New Kundan Set!',
            'layout' => SocialPost::LAYOUT_ALBUM,
            'status' => SocialPost::STATUS_PUBLISHED,
            'video_path' => $relativePath,
        ]);

        Http::fake([
            'https://api.telegram.org/bottg-token/sendVideo' => Http::response([
                'ok' => true,
                'result' => ['message_id' => 42],
            ], 200),
            'https://graph.threads.net/v1.0/th-user-1/threads' => Http::response(['id' => 'th_c_1'], 200),
            'https://graph.threads.net/v1.0/th-user-1/threads_publish' => Http::response(['id' => 'th_p_1'], 200),
            'https://www.googleapis.com/upload/youtube/v3/videos*' => Http::response(['id' => 'ytShort123'], 200),
        ]);

        $results = app(MetaGraphSocialPublisher::class)->publish($post, [
            SocialPostPublication::CHANNEL_TELEGRAM,
            SocialPostPublication::CHANNEL_THREADS,
            SocialPostPublication::CHANNEL_YOUTUBE,
        ]);

        $this->assertSame(SocialPostPublication::STATUS_SUCCESS, $results['telegram']->status);
        $this->assertSame('https://t.me/sundoritoma/42', $results['telegram']->external_url);
        $this->assertSame(SocialPostPublication::STATUS_SUCCESS, $results['threads']->status);
        $this->assertSame(SocialPostPublication::STATUS_SUCCESS, $results['youtube']->status);
        $this->assertSame('https://www.youtube.com/shorts/ytShort123', $results['youtube']->external_url);

        // Temp MP4 cleaned up after all succeeded
        $this->assertFalse(is_file($absolutePath));
    }

    #[Test]
    public function cleanup_command_deletes_orphan_videos_older_than_24_hours_only(): void
    {
        $dir = public_path('uploads/social-videos');
        File::ensureDirectoryExists($dir);

        $oldRel = 'uploads/social-videos/old_'.uniqid().'.mp4';
        $freshRel = 'uploads/social-videos/fresh_'.uniqid().'.mp4';

        file_put_contents(public_path($oldRel), 'old-bytes');
        touch(public_path($oldRel), now()->subHours(30)->getTimestamp());

        file_put_contents(public_path($freshRel), 'fresh-bytes');

        $oldPost = SocialPost::query()->create([
            'body' => 'Old abandoned video',
            'layout' => SocialPost::LAYOUT_ALBUM,
            'status' => SocialPost::STATUS_FAILED,
            'video_path' => $oldRel,
        ]);

        $freshPost = SocialPost::query()->create([
            'body' => 'Fresh video',
            'layout' => SocialPost::LAYOUT_ALBUM,
            'status' => SocialPost::STATUS_DRAFT,
            'video_path' => $freshRel,
        ]);

        try {
            $this->artisan('social:cleanup-orphan-videos')->assertSuccessful();

            $this->assertFalse(is_file(public_path($oldRel)));
            $this->assertNull($oldPost->fresh()->video_path);

            $this->assertTrue(is_file(public_path($freshRel)));
            $this->assertSame($freshRel, $freshPost->fresh()->video_path);
        } finally {
            @unlink(public_path($oldRel));
            @unlink(public_path($freshRel));
        }
    }
}
