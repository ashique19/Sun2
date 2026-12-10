<?php

namespace App\Services\Social;

use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use App\Support\StorefrontAssets;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class ThreadsSocialPublisher
{
    public function publish(SocialPost $post): SocialPostPublication
    {
        $token = trim((string) config('services.threads.access_token', ''));
        $userId = trim((string) config('services.threads.user_id', ''));

        if ($token === '' || $userId === '') {
            return $this->recordFailure(
                $post,
                'Threads is not configured yet (set THREADS_ACCESS_TOKEN and THREADS_USER_ID).',
            );
        }

        $text = Str::limit(trim((string) $post->body)."\n".route('social-post.show', $post), 500, '…');
        $payload = ['text' => $text];

        if ($post->hasVideo()) {
            $payload['media_type'] = 'VIDEO';
            $payload['video_url'] = $post->temporaryVideoPublicUrl();
        } else {
            $imagePath = $post->collage_path ?: $post->thumbnail_path;
            $imageUrl = $imagePath ? StorefrontAssets::url($imagePath) : null;
            if (is_string($imageUrl) && str_starts_with($imageUrl, '/')) {
                $imageUrl = rtrim((string) config('app.url'), '/').$imageUrl;
            }

            if (is_string($imageUrl) && $imageUrl !== '') {
                $payload['media_type'] = 'IMAGE';
                $payload['image_url'] = $imageUrl;
            } else {
                $payload['media_type'] = 'TEXT';
            }
        }

        try {
            $create = Http::timeout(30)
                ->withToken($token)
                ->acceptJson()
                ->post("https://graph.threads.net/v1.0/{$userId}/threads", $payload);

            if (! $create->successful()) {
                $error = (string) ($create->json('error.message') ?: 'Threads container failed (HTTP '.$create->status().')');

                return $this->recordFailure($post, $error);
            }

            $creationId = (string) ($create->json('id') ?? '');
            if ($creationId === '') {
                return $this->recordFailure($post, 'Threads API did not return a creation id.');
            }

            $publish = Http::timeout(30)
                ->withToken($token)
                ->acceptJson()
                ->post("https://graph.threads.net/v1.0/{$userId}/threads_publish", [
                    'creation_id' => $creationId,
                ]);

            if (! $publish->successful()) {
                $error = (string) ($publish->json('error.message') ?: 'Threads publish failed (HTTP '.$publish->status().')');

                return $this->recordFailure($post, $error);
            }

            $threadId = (string) ($publish->json('id') ?? '');

            return SocialPostPublication::query()->create([
                'social_post_id' => $post->id,
                'channel' => SocialPostPublication::CHANNEL_THREADS,
                'status' => SocialPostPublication::STATUS_SUCCESS,
                'external_id' => $threadId !== '' ? $threadId : $creationId,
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
            'channel' => SocialPostPublication::CHANNEL_THREADS,
            'status' => SocialPostPublication::STATUS_FAILED,
            'error' => Str::limit($error, 500),
        ]);
    }
}
