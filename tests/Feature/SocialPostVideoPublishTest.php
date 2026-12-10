<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use App\Services\Social\MetaGraphSocialPublisher;
use App\Support\VideoEmbed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SocialPostVideoPublishTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function video_social_post_publishes_reels_syncs_product_url_and_deletes_temp_mp4(): void
    {
        config([
            'app.url' => 'https://sundoritoma.com',
            'facebook.messenger.page_id' => '123456789',
            'facebook.messenger.page_access_token' => 'test-page-token',
            'facebook.graph_version' => 'v25.0',
        ]);

        // Create a temporary MP4 file under public/uploads/social-videos
        $relativePath = 'uploads/social-videos/test_reel_'.uniqid().'.mp4';
        $absolutePath = public_path($relativePath);
        File::ensureDirectoryExists(dirname($absolutePath));
        file_put_contents($absolutePath, 'fake-mp4-bytes');

        $product = Product::query()->create([
            'name' => 'Oxidized Bangles',
            'slug' => 'oxidized-bangles-video',
            'sku' => 'OB-V1',
            'price' => 350,
            'is_published' => true,
            'display_order' => 1,
        ]);

        $post = SocialPost::query()->create([
            'body' => 'New oxidized bangles reel!',
            'layout' => SocialPost::LAYOUT_ALBUM,
            'status' => SocialPost::STATUS_DRAFT,
            'video_path' => $relativePath,
        ]);
        $post->products()->attach($product->id, ['sort_order' => 1]);

        Http::fake([
            'https://graph.facebook.com/v25.0/123456789/video_reels' => Http::sequence()
                ->push(['video_id' => '987654321'], 200)
                ->push(['success' => true], 200),
            'https://rupload.facebook.com/video-upload/v25.0/987654321' => Http::response(['success' => true], 200),
            'https://graph.facebook.com/v25.0/123456789*' => Http::response([
                'instagram_business_account' => ['id' => 'ig_999'],
            ], 200),
            'https://graph.facebook.com/v25.0/ig_999/media' => Http::response(['id' => 'ig_container_1'], 200),
            'https://graph.facebook.com/v25.0/ig_999/media_publish' => Http::response(['id' => 'ig_media_1'], 200),
            'https://graph.facebook.com/v25.0/ig_media_1*' => Http::response(['permalink' => 'https://www.instagram.com/reel/ABC123/'], 200),
        ]);

        $publisher = app(MetaGraphSocialPublisher::class);
        $results = $publisher->publish($post, [
            SocialPostPublication::CHANNEL_FACEBOOK,
            SocialPostPublication::CHANNEL_INSTAGRAM,
        ]);

        $this->assertSame(SocialPostPublication::STATUS_SUCCESS, $results['facebook']->status);
        $this->assertSame('https://www.facebook.com/reel/987654321', $results['facebook']->external_url);
        $this->assertSame(SocialPostPublication::STATUS_SUCCESS, $results['instagram']->status);
        $this->assertSame('https://www.instagram.com/reel/ABC123/', $results['instagram']->external_url);

        $post->refresh();
        $product->refresh();

        // Permanent Reel URL saved on both SocialPost and linked Product
        $this->assertSame('https://www.facebook.com/reel/987654321', $post->video_url);
        $this->assertSame('https://www.facebook.com/reel/987654321', $product->video_url);

        // Temporary local MP4 deleted from hosting disk
        $this->assertNull($post->video_path);
        $this->assertFalse(is_file($absolutePath));
    }

    #[Test]
    public function video_embed_helper_builds_zero_bandwidth_iframes(): void
    {
        $this->assertSame(
            'https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0',
            VideoEmbed::iframeUrl('https://www.youtube.com/shorts/dQw4w9WgXcQ'),
        );
        $this->assertSame(
            'https://www.facebook.com/plugins/video.php?href=https%3A%2F%2Fwww.facebook.com%2Freel%2F987654321&show_text=false',
            VideoEmbed::iframeUrl('https://www.facebook.com/reel/987654321'),
        );
        $this->assertNull(VideoEmbed::iframeUrl('https://www.instagram.com/reel/ABC123/'));
        $this->assertSame('Facebook Reel', VideoEmbed::platformLabel('https://www.facebook.com/reel/987654321'));
    }
}
