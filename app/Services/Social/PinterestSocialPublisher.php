<?php

namespace App\Services\Social;

use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use App\Support\StorefrontAssets;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class PinterestSocialPublisher
{
    public function publish(SocialPost $post): SocialPostPublication
    {
        $token = trim((string) config('services.pinterest.access_token', ''));
        $boardId = trim((string) config('services.pinterest.board_id', ''));

        if ($token === '' || $boardId === '') {
            return $this->recordFailure(
                $post,
                'Pinterest is not configured yet (set PINTEREST_ACCESS_TOKEN and PINTEREST_BOARD_ID).',
            );
        }

        $imagePath = $post->collage_path ?: $post->thumbnail_path;
        $imageUrl = $imagePath ? StorefrontAssets::url($imagePath) : null;
        if (! is_string($imageUrl) || $imageUrl === '') {
            return $this->recordFailure($post, 'No image available to pin on Pinterest.');
        }

        if (str_starts_with($imageUrl, '/')) {
            $imageUrl = rtrim((string) config('app.url'), '/').$imageUrl;
        }

        $body = trim((string) $post->body);
        $title = Str::limit($body !== '' ? $body : 'Sundoritoma Collection', 100, '');
        $description = Str::limit($body, 500, '…');
        $link = route('social-post.show', $post);

        try {
            $response = Http::timeout(20)
                ->withToken($token)
                ->acceptJson()
                ->post('https://api.pinterest.com/v5/pins', [
                    'board_id' => $boardId,
                    'title' => $title,
                    'description' => $description,
                    'link' => $link,
                    'media_source' => [
                        'source_type' => 'image_url',
                        'url' => $imageUrl,
                    ],
                ]);

            if (! $response->successful()) {
                $error = (string) ($response->json('message') ?: 'Pinterest API error (HTTP '.$response->status().')');

                return $this->recordFailure($post, $error);
            }

            $pinId = (string) ($response->json('id') ?? '');

            return SocialPostPublication::query()->create([
                'social_post_id' => $post->id,
                'channel' => SocialPostPublication::CHANNEL_PINTEREST,
                'status' => SocialPostPublication::STATUS_SUCCESS,
                'external_post_id' => $pinId !== '' ? $pinId : null,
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
            'channel' => SocialPostPublication::CHANNEL_PINTEREST,
            'status' => SocialPostPublication::STATUS_FAILED,
            'error_message' => Str::limit($error, 500),
        ]);
    }
}
