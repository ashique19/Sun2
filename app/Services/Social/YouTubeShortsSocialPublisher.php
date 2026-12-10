<?php

namespace App\Services\Social;

use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class YouTubeShortsSocialPublisher
{
    public function publish(SocialPost $post): SocialPostPublication
    {
        $token = trim((string) config('services.youtube.access_token', ''));

        if ($token === '') {
            return $this->recordFailure(
                $post,
                'YouTube Shorts is not configured yet (set YOUTUBE_ACCESS_TOKEN).',
            );
        }

        $videoPath = trim((string) ($post->video_path ?? ''));
        $absolutePath = $videoPath !== '' ? public_path(ltrim($videoPath, '/')) : '';
        if ($videoPath === '' || ! is_file($absolutePath)) {
            return $this->recordFailure($post, 'YouTube Shorts requires an attached video file.');
        }

        $body = trim((string) $post->body);
        $title = Str::limit($body !== '' ? $body : 'Sundoritoma Jewelry #Shorts', 95, '');
        if (! str_contains(strtolower($title), '#shorts')) {
            $title = trim($title.' #Shorts');
        }

        $description = trim($body."\n\n".route('social-post.show', $post));
        $metadata = json_encode([
            'snippet' => [
                'title' => $title,
                'description' => $description,
                'categoryId' => '26', // Howto & Style
            ],
            'status' => [
                'privacyStatus' => 'public',
                'selfDeclaredMadeForKids' => false,
            ],
        ], JSON_UNESCAPED_UNICODE);

        try {
            $response = Http::timeout(90)
                ->withToken($token)
                ->acceptJson()
                ->attach('metadata', (string) $metadata, 'metadata.json', ['Content-Type' => 'application/json; charset=UTF-8'])
                ->attach('media', (string) file_get_contents($absolutePath), basename($absolutePath), ['Content-Type' => 'video/mp4'])
                ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=multipart&part=snippet,status');

            if (! $response->successful()) {
                $error = (string) ($response->json('error.message') ?: 'YouTube API error (HTTP '.$response->status().')');

                return $this->recordFailure($post, $error);
            }

            $videoId = (string) ($response->json('id') ?? '');

            return SocialPostPublication::query()->create([
                'social_post_id' => $post->id,
                'channel' => SocialPostPublication::CHANNEL_YOUTUBE,
                'status' => SocialPostPublication::STATUS_SUCCESS,
                'external_id' => $videoId !== '' ? $videoId : null,
                'external_url' => $videoId !== '' ? 'https://www.youtube.com/shorts/'.$videoId : null,
                'published_at' => now(),
            ]);
        } catch (Throwable $e) {
            return $this->recordFailure($post, $e->getMessage());
        }
    }

    private function recordFailure(SocialPost $post, string $error): SocialPostPublication
    {
        return SocialPostPublication::query()->create([
            'social_post_id' => $post->id,
            'channel' => SocialPostPublication::CHANNEL_YOUTUBE,
            'status' => SocialPostPublication::STATUS_FAILED,
            'error' => Str::limit($error, 500),
        ]);
    }
}
