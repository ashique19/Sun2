<?php

namespace App\Services\Social;

use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use App\Support\StorefrontAssets;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class TelegramSocialPublisher
{
    public function publish(SocialPost $post): SocialPostPublication
    {
        $botToken = trim((string) config('services.telegram.bot_token', ''));
        $channelId = trim((string) config('services.telegram.channel_id', ''));

        if ($botToken === '' || $channelId === '') {
            return $this->recordFailure(
                $post,
                'Telegram is not configured yet (set TELEGRAM_BOT_TOKEN and TELEGRAM_CHANNEL_ID).',
            );
        }

        $caption = Str::limit(trim((string) $post->body)."\n\n".route('social-post.show', $post), 1024, '…');
        $baseUrl = "https://api.telegram.org/bot{$botToken}";

        try {
            if ($post->hasVideo()) {
                $response = Http::timeout(45)
                    ->acceptJson()
                    ->post("{$baseUrl}/sendVideo", [
                        'chat_id' => $channelId,
                        'video' => $post->temporaryVideoPublicUrl(),
                        'caption' => $caption,
                    ]);
            } else {
                $imagePath = $post->collage_path ?: $post->thumbnail_path;
                $imageUrl = $imagePath ? StorefrontAssets::url($imagePath) : null;
                if (is_string($imageUrl) && str_starts_with($imageUrl, '/')) {
                    $imageUrl = rtrim((string) config('app.url'), '/').$imageUrl;
                }

                if (is_string($imageUrl) && $imageUrl !== '') {
                    $response = Http::timeout(25)
                        ->acceptJson()
                        ->post("{$baseUrl}/sendPhoto", [
                            'chat_id' => $channelId,
                            'photo' => $imageUrl,
                            'caption' => $caption,
                        ]);
                } else {
                    $response = Http::timeout(20)
                        ->acceptJson()
                        ->post("{$baseUrl}/sendMessage", [
                            'chat_id' => $channelId,
                            'text' => $caption,
                        ]);
                }
            }

            if (! $response->successful() || ! (bool) $response->json('ok')) {
                $error = (string) ($response->json('description') ?: 'Telegram API error (HTTP '.$response->status().')');

                return $this->recordFailure($post, $error);
            }

            $messageId = (string) ($response->json('result.message_id') ?? '');
            $username = ltrim($channelId, '@');
            $externalUrl = ($messageId !== '' && ! str_starts_with($channelId, '-100'))
                ? "https://t.me/{$username}/{$messageId}"
                : null;

            return SocialPostPublication::query()->create([
                'social_post_id' => $post->id,
                'channel' => SocialPostPublication::CHANNEL_TELEGRAM,
                'status' => SocialPostPublication::STATUS_SUCCESS,
                'external_id' => $messageId !== '' ? $messageId : null,
                'external_url' => $externalUrl,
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
            'channel' => SocialPostPublication::CHANNEL_TELEGRAM,
            'status' => SocialPostPublication::STATUS_FAILED,
            'error' => Str::limit($error, 500),
        ]);
    }
}
