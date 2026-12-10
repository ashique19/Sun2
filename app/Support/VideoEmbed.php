<?php

namespace App\Support;

class VideoEmbed
{
    /**
     * Convert a YouTube (Shorts/watch/youtu.be) or Facebook Reel/video URL into an embeddable iframe URL.
     * Returns null when the platform does not support direct iframe embedding (e.g. Instagram/TikTok).
     */
    public static function iframeUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        // YouTube Shorts / watch / youtu.be
        if (preg_match('~(?:youtube\.com/(?:shorts/|watch\?v=|embed/)|youtu\.be/)([A-Za-z0-9_-]{6,})~i', $url, $m) === 1) {
            return 'https://www.youtube.com/embed/'.$m[1].'?rel=0';
        }

        // Facebook Reel / video
        if (preg_match('~facebook\.com/(?:reel/|watch/|[^/]+/videos/)~i', $url) === 1) {
            return 'https://www.facebook.com/plugins/video.php?href='.rawurlencode($url).'&show_text=false';
        }

        return null;
    }

    public static function platformLabel(?string $url): string
    {
        $url = strtolower(trim((string) $url));

        return match (true) {
            str_contains($url, 'facebook.com') || str_contains($url, 'fb.watch') => 'Facebook Reel',
            str_contains($url, 'instagram.com') => 'Instagram Reel',
            str_contains($url, 'youtube.com') || str_contains($url, 'youtu.be') => 'YouTube Video',
            str_contains($url, 'tiktok.com') => 'TikTok Video',
            str_contains($url, 'pinterest.com') => 'Pinterest Video',
            default => 'Product Video',
        };
    }
}
