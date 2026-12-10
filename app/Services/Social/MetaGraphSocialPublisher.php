<?php

namespace App\Services\Social;

use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use App\Services\Facebook\FacebookPageTokenService;
use App\Support\StorefrontAssets;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MetaGraphSocialPublisher
{
    public function __construct(
        private FacebookPageTokenService $tokens,
    ) {}

    /**
     * Publish (or re-publish) a social post to the given Meta channels.
     *
     * Creates new rows in `social_post_publications` for each channel attempt.
     * When a selected channel is not configured, a failed row is still stored with a reason.
     *
     * @param  list<string>  $channels
     * @return array<string, SocialPostPublication>
     */
    public function publish(SocialPost $post, array $channels = [
        SocialPostPublication::CHANNEL_FACEBOOK,
    ]): array
    {
        $post->loadMissing(['products', 'publications']);

        $results = [];

        foreach ($this->normalizeChannels($channels) as $channel) {
            $results[$channel] = $this->publishChannel($post, $channel);
        }

        $this->finalizeVideoAfterPublish($post, $results);

        return $results;
    }

    /**
     * Publish a single channel and persist a publication row.
     */
    public function publishChannel(SocialPost $post, string $channel): SocialPostPublication
    {
        $post->loadMissing(['products', 'publications']);

        return match ($channel) {
            SocialPostPublication::CHANNEL_FACEBOOK => $this->publishFacebook($post, requireAttempt: true),
            SocialPostPublication::CHANNEL_INSTAGRAM => $this->publishInstagram($post, requireAttempt: true),
            SocialPostPublication::CHANNEL_PINTEREST => app(PinterestSocialPublisher::class)->publish($post),
            SocialPostPublication::CHANNEL_THREADS => app(ThreadsSocialPublisher::class)->publish($post),
            SocialPostPublication::CHANNEL_TELEGRAM => app(TelegramSocialPublisher::class)->publish($post),
            SocialPostPublication::CHANNEL_YOUTUBE => app(YouTubeShortsSocialPublisher::class)->publish($post),
            default => throw new RuntimeException('Unsupported social channel: '.$channel),
        };
    }

    /**
     * @param  list<string>  $channels
     * @return list<string>
     */
    private function normalizeChannels(array $channels): array
    {
        $allowed = [
            SocialPostPublication::CHANNEL_FACEBOOK,
            SocialPostPublication::CHANNEL_INSTAGRAM,
            SocialPostPublication::CHANNEL_PINTEREST,
            SocialPostPublication::CHANNEL_THREADS,
            SocialPostPublication::CHANNEL_TELEGRAM,
            SocialPostPublication::CHANNEL_YOUTUBE,
        ];

        $normalized = [];
        foreach ($channels as $channel) {
            $channel = strtolower(trim((string) $channel));
            if (in_array($channel, $allowed, true) && ! in_array($channel, $normalized, true)) {
                $normalized[] = $channel;
            }
        }

        return $normalized;
    }

    private function fbEnabled(): bool
    {
        return $this->pageToken() !== '' && $this->pageId() !== '';
    }

    private function igEnabled(): bool
    {
        // We currently infer the IG account id from the FB Page via Graph.
        return $this->fbEnabled();
    }

    private function graphVersion(): string
    {
        return $this->tokens->graphVersion();
    }

    private function pageToken(): string
    {
        return $this->tokens->token();
    }

    private function pageId(): string
    {
        return $this->tokens->pageId();
    }

    private function noteTokenFailure(string $message): void
    {
        if (str_contains(strtolower($message), 'access token')
            || str_contains(strtolower($message), 'oauth')
            || str_contains(strtolower($message), 'session has expired')) {
            $this->tokens->invalidateStatusCache();
        }
    }

    /**
     * @return list<string>
     */
    private function imageUrlsForPost(SocialPost $post): array
    {
        return array_values(array_map(
            static fn (array $item): string => $item['image_url'],
            $this->facebookMediaItems($post),
        ));
    }

    /**
     * Images Facebook should receive (collage = one composed file, else album rows).
     *
     * @return list<array{image_url: string, image_path: ?string, caption: ?string}>
     */
    public function facebookPublishMediaItems(SocialPost $post): array
    {
        $post->loadMissing('products');

        return $this->primaryFacebookMediaItems($post);
    }

    /**
     * Upload one unpublished album photo. Prefer a local file so Graph does not
     * fetch sundoritoma.com (that round-trip is what trips host connection timeouts).
     *
     * @param  array{image_url: string, image_path?: ?string, caption?: ?string}  $item
     */
    public function uploadFacebookUnpublishedPhoto(array $item): string
    {
        if (! $this->fbEnabled()) {
            throw new RuntimeException('Facebook Page access token or Page ID is not configured.');
        }

        $imageUrl = trim((string) ($item['image_url'] ?? ''));
        if ($imageUrl === '') {
            throw new RuntimeException('Album photo is missing an image URL.');
        }

        $caption = isset($item['caption']) ? trim((string) $item['caption']) : '';
        $path = isset($item['image_path']) && is_string($item['image_path'])
            ? $item['image_path']
            : null;

        $response = $this->postFacebookPhoto(
            published: false,
            imageUrl: $imageUrl,
            imagePath: $path,
            caption: $caption !== '' ? $caption : null,
        );

        if (! $response->successful()) {
            throw new RuntimeException('Facebook album photo upload failed: '.$response->body());
        }

        $mediaId = $response->json('id');
        if (! is_string($mediaId) && ! is_numeric($mediaId)) {
            throw new RuntimeException('Facebook album photo upload missing id.');
        }

        return (string) $mediaId;
    }

    /**
     * @param  list<string>  $mediaFbids
     */
    public function completeFacebookAlbum(SocialPost $post, array $mediaFbids): SocialPostPublication
    {
        $post->loadMissing('products');

        $publication = new SocialPostPublication([
            'channel' => SocialPostPublication::CHANNEL_FACEBOOK,
            'status' => SocialPostPublication::STATUS_PENDING,
        ]);
        $publication->social_post_id = $post->id;

        try {
            if (! $this->fbEnabled()) {
                throw new RuntimeException('Facebook Page access token or Page ID is not configured.');
            }

            $message = trim($post->body);
            if ($message === '') {
                throw new RuntimeException('Post body is empty.');
            }

            $mediaFbids = array_values(array_filter($mediaFbids, fn (string $id): bool => $id !== ''));
            if ($mediaFbids === []) {
                throw new RuntimeException('No images available for publishing.');
            }

            $result = $this->publishFacebookAlbumFeed($mediaFbids, $message);

            $publication->fill([
                'external_id' => $result['id'],
                'external_url' => $result['permalink'] ?? ('https://www.facebook.com/'.$result['id']),
                'status' => SocialPostPublication::STATUS_SUCCESS,
                'published_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $this->noteTokenFailure($e->getMessage());
            $publication->fill([
                'status' => SocialPostPublication::STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);
        }

        $publication->save();

        return $publication;
    }

    /**
     * Album media: each product image paired with its Bangla + store URL photo caption.
     *
     * @return list<array{image_url: string, image_path: ?string, caption: ?string}>
     */
    private function facebookMediaItems(SocialPost $post): array
    {
        $items = [];

        foreach ($post->products as $product) {
            $pivot = $product->pivot;
            $path = $pivot ? SocialPost::pivotSelectedImagePath($pivot) : null;

            // Legacy posts without selected_image_path honor the post-level image_source.
            if ($path === null && $pivot) {
                $path = match ((string) $post->image_source) {
                    SocialPost::IMAGE_SOURCE_PRICED => $pivot->priced_snapshot_path,
                    default => $pivot->thumb_snapshot_path,
                };
                $path = is_string($path) && trim($path) !== '' ? trim($path) : null;
            }

            $url = StorefrontAssets::mediumUrl($path) ?? StorefrontAssets::url($path);

            if (! $url) {
                continue;
            }

            $items[] = [
                'image_url' => $url,
                'image_path' => $path,
                'caption' => SocialPost::productImageCaption($product),
            ];
        }

        return $items;
    }

    private function publishFacebook(SocialPost $post, bool $requireAttempt = false): ?SocialPostPublication
    {
        if (! $this->fbEnabled()) {
            if (! $requireAttempt) {
                return null;
            }

            return $this->failedPublication(
                $post,
                SocialPostPublication::CHANNEL_FACEBOOK,
                'Facebook Page access token or Page ID is not configured.',
            );
        }

        $token = $this->pageToken();
        $pageId = $this->pageId();
        $version = $this->graphVersion();

        $publication = new SocialPostPublication([
            'channel' => SocialPostPublication::CHANNEL_FACEBOOK,
            'status' => SocialPostPublication::STATUS_PENDING,
        ]);
        $publication->social_post_id = $post->id;

        try {
            $message = trim($post->body);
            if ($message === '') {
                throw new RuntimeException('Post body is empty.');
            }

            if ($post->hasVideo()) {
                return $this->publishFacebookReel($post, $publication, $token, $pageId, $version, $message);
            }

            $mediaItems = $this->primaryFacebookMediaItems($post);
            if ($mediaItems === []) {
                throw new RuntimeException('No images available for publishing.');
            }

            // Album (1+ photos): post message = custom text; each photo caption = Bangla text + product URL.
            // Collage (single composed image): keep custom text as the published photo caption.
            if ((string) $post->layout === SocialPost::LAYOUT_COLLAGE && count($mediaItems) === 1) {
                $result = $this->publishFacebookSinglePhoto(
                    $pageId,
                    $version,
                    $token,
                    $mediaItems[0]['image_url'],
                    $message,
                );
            } else {
                $result = $this->publishFacebookAlbum($mediaItems, $message);
            }

            $externalId = $result['id'];
            $permalink = $result['permalink'] ?? null;

            $publication->fill([
                'external_id' => $externalId,
                'external_url' => $permalink ?: ($externalId ? 'https://www.facebook.com/'.$externalId : null),
                'status' => SocialPostPublication::STATUS_SUCCESS,
                'published_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $this->noteTokenFailure($e->getMessage());
            $publication->fill([
                'status' => SocialPostPublication::STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);
        }

        $publication->save();

        return $publication;
    }

    /**
     * @return list<array{image_url: string, image_path: ?string, caption: ?string}>
     */
    private function primaryFacebookMediaItems(SocialPost $post): array
    {
        $layout = (string) $post->layout;

        if ($layout === SocialPost::LAYOUT_COLLAGE) {
            $collagePath = $post->collage_path ?: $post->thumbnail_path;
            $url = StorefrontAssets::mediumUrl($collagePath) ?? StorefrontAssets::url($collagePath);

            if ($url) {
                return [[
                    'image_url' => $url,
                    'image_path' => is_string($collagePath) ? $collagePath : null,
                    'caption' => null,
                ]];
            }
        }

        return $this->facebookMediaItems($post);
    }

    /**
     * @return array{id: string, permalink: ?string}
     */
    private function publishFacebookSinglePhoto(
        string $pageId,
        string $version,
        string $token,
        string $imageUrl,
        string $caption,
    ): array {
        $response = $this->postFacebookPhoto(
            published: true,
            imageUrl: $imageUrl,
            imagePath: null,
            caption: $caption,
        );

        if (! $response->successful()) {
            throw new RuntimeException('Facebook publish failed: '.$response->body());
        }

        $postId = $response->json('post_id') ?? $response->json('id');
        $postId = is_string($postId) || is_numeric($postId) ? (string) $postId : '';

        if ($postId === '') {
            throw new RuntimeException('Facebook photo publish response missing id.');
        }

        return [
            'id' => $postId,
            'permalink' => $this->facebookPermalink($pageId, $version, $token, $postId),
        ];
    }

    /**
     * @param  list<array{image_url: string, image_path?: ?string, caption?: ?string}>  $mediaItems
     * @return array{id: string, permalink: ?string}
     */
    private function publishFacebookAlbum(
        array $mediaItems,
        string $message,
    ): array {
        $mediaFbids = [];

        foreach ($mediaItems as $item) {
            $mediaFbids[] = $this->uploadFacebookUnpublishedPhoto($item);
        }

        return $this->publishFacebookAlbumFeed($mediaFbids, $message);
    }

    /**
     * @param  list<string>  $mediaFbids
     * @return array{id: string, permalink: ?string}
     */
    private function publishFacebookAlbumFeed(array $mediaFbids, string $message): array
    {
        $pageId = $this->pageId();
        $version = $this->graphVersion();
        $token = $this->pageToken();

        $attachedMedia = array_map(
            static fn (string $id): array => ['media_fbid' => $id],
            $mediaFbids,
        );

        $response = Http::timeout(15)
            ->connectTimeout(5)
            ->withToken($token)
            ->acceptJson()
            ->asJson()
            ->post('https://graph.facebook.com/'.$version.'/'.$pageId.'/feed', [
                'message' => $message,
                'attached_media' => $attachedMedia,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Facebook album publish failed: '.$response->body());
        }

        $externalId = $response->json('id');
        $externalId = is_string($externalId) || is_numeric($externalId) ? (string) $externalId : '';

        if ($externalId === '') {
            throw new RuntimeException('Facebook album publish response missing id.');
        }

        return [
            'id' => $externalId,
            'permalink' => $this->facebookPermalink($pageId, $version, $token, $externalId)
                ?? (is_string($response->json('permalink_url')) ? $response->json('permalink_url') : null),
        ];
    }

    /**
     * @return Response
     */
    private function postFacebookPhoto(
        bool $published,
        string $imageUrl,
        ?string $imagePath,
        ?string $caption,
    ) {
        $pageId = $this->pageId();
        $version = $this->graphVersion();
        $token = $this->pageToken();
        $endpoint = 'https://graph.facebook.com/'.$version.'/'.$pageId.'/photos';
        $localPath = $this->readableImagePath($imagePath, $imageUrl);

        $fields = [
            'published' => $published,
        ];

        if (is_string($caption) && $caption !== '') {
            $fields['caption'] = $caption;
        }

        $request = Http::timeout(15)
            ->connectTimeout(5)
            ->withToken($token)
            ->acceptJson();

        if ($localPath !== null) {
            $handle = fopen($localPath, 'r');
            if ($handle !== false) {
                return $request
                    ->attach('source', $handle, basename($localPath))
                    ->post($endpoint, $fields);
            }
        }

        $fields['url'] = $imageUrl;

        return $request->asJson()->post($endpoint, $fields);
    }

    private function readableImagePath(?string $relativePath, string $imageUrl): ?string
    {
        $candidates = [];

        if (is_string($relativePath) && trim($relativePath) !== '') {
            $candidates[] = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        }

        $fromUrl = StorefrontAssets::toRelativePath($imageUrl);
        if ($fromUrl) {
            $candidates[] = $fromUrl;
        }

        $expanded = [];
        foreach ($candidates as $relative) {
            $expanded[] = $relative;
            if (preg_match('/_(xs|sm|md|lg)(\.[a-zA-Z0-9]+)$/i', $relative)) {
                $expanded[] = (string) preg_replace('/_(xs|sm|md|lg)(\.[a-zA-Z0-9]+)$/i', '_md$2', $relative);
            } else {
                $expanded[] = (string) preg_replace('/(\.[a-zA-Z0-9]+)$/i', '_md$1', $relative);
            }
        }

        foreach (array_unique(array_filter($expanded)) as $relative) {
            $absolute = public_path($relative);
            if (is_file($absolute) && is_readable($absolute)) {
                return $absolute;
            }
        }

        return null;
    }

    private function facebookPermalink(string $pageId, string $version, string $token, string $objectId): ?string
    {
        try {
            $response = Http::timeout(5)
                ->connectTimeout(3)
                ->withToken($token)
                ->acceptJson()
                ->get('https://graph.facebook.com/'.$version.'/'.$objectId, [
                    'fields' => 'permalink_url',
                ]);

            $permalink = $response->json('permalink_url');

            return is_string($permalink) && $permalink !== '' ? $permalink : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function publishInstagram(SocialPost $post, bool $requireAttempt = false): ?SocialPostPublication
    {
        if (! $this->igEnabled()) {
            if (! $requireAttempt) {
                return null;
            }

            return $this->failedPublication(
                $post,
                SocialPostPublication::CHANNEL_INSTAGRAM,
                'Instagram requires a configured Facebook Page access token and Page ID.',
            );
        }

        $token = $this->pageToken();
        $pageId = $this->pageId();
        $version = $this->graphVersion();

        $publication = new SocialPostPublication([
            'channel' => SocialPostPublication::CHANNEL_INSTAGRAM,
            'status' => SocialPostPublication::STATUS_PENDING,
        ]);
        $publication->social_post_id = $post->id;

        try {
            // Infer IG Business account id from the linked FB Page.
            $igAccountId = $this->instagramAccountId($token, $pageId, $version);
            if ($igAccountId === '') {
                throw new RuntimeException('Unable to resolve Instagram business account id from FB Page.');
            }

            if ($post->hasVideo()) {
                return $this->publishInstagramReel($post, $publication, $token, $igAccountId, $version);
            }

            $layout = (string) $post->layout;
            $imageUrl = null;
            if ($layout === SocialPost::LAYOUT_COLLAGE) {
                $collagePath = $post->collage_path ?: $post->thumbnail_path;
                $imageUrl = StorefrontAssets::mediumUrl($collagePath) ?? StorefrontAssets::url($collagePath);
            }

            if (! $imageUrl) {
                $imageUrl = $this->imageUrlsForPost($post)[0] ?? null;
            }

            if (! $imageUrl) {
                throw new RuntimeException('No images available for Instagram publishing.');
            }

            $caption = trim($post->body);
            if ($caption === '') {
                throw new RuntimeException('Post body is empty.');
            }

            // v1: publish single media post (carousel support can be added later).
            $create = Http::timeout(20)
                ->withToken($token)
                ->acceptJson()
                ->asJson()
                ->post('https://graph.facebook.com/'.$version.'/'.$igAccountId.'/media', [
                    'image_url' => $imageUrl,
                    'caption' => $caption,
                ]);

            if (! $create->successful()) {
                throw new RuntimeException('Instagram create media failed: '.$create->body());
            }

            $creationId = $create->json('id') ?? $create->json('creation_id');
            if (! is_string($creationId) || $creationId === '') {
                throw new RuntimeException('Instagram create media response missing id.');
            }

            $publish = Http::timeout(20)
                ->withToken($token)
                ->acceptJson()
                ->asJson()
                ->post('https://graph.facebook.com/'.$version.'/'.$igAccountId.'/media_publish', [
                    'creation_id' => $creationId,
                ]);

            if (! $publish->successful()) {
                throw new RuntimeException('Instagram publish failed: '.$publish->body());
            }

            $externalId = $publish->json('id') ?? $creationId;
            $permalink = $publish->json('permalink_url');

            $publication->fill([
                'external_id' => is_string($externalId) ? $externalId : null,
                'external_url' => is_string($permalink) ? $permalink : null,
                'status' => SocialPostPublication::STATUS_SUCCESS,
                'published_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $this->noteTokenFailure($e->getMessage());
            $publication->fill([
                'status' => SocialPostPublication::STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);
        }

        $publication->save();

        return $publication;
    }

    public function failChannelAttempt(SocialPost $post, string $channel, string $error): SocialPostPublication
    {
        return $this->failedPublication($post, $channel, $error);
    }

    private function failedPublication(SocialPost $post, string $channel, string $error): SocialPostPublication
    {
        $publication = new SocialPostPublication([
            'channel' => $channel,
            'status' => SocialPostPublication::STATUS_FAILED,
            'error' => $error,
        ]);
        $publication->social_post_id = $post->id;
        $publication->save();

        return $publication;
    }

    private function instagramAccountId(string $token, string $pageId, string $version): string
    {
        $response = Http::timeout(15)
            ->withToken($token)
            ->acceptJson()
            ->asJson()
            ->get('https://graph.facebook.com/'.$version.'/'.$pageId, [
                'fields' => 'instagram_business_account{id}',
            ]);

        if (! $response->successful()) {
            return '';
        }

        $id = data_get($response->json(), 'instagram_business_account.id');

        return is_string($id) ? $id : '';
    }

    private function publishFacebookReel(
        SocialPost $post,
        SocialPostPublication $publication,
        string $token,
        string $pageId,
        string $version,
        string $message,
    ): SocialPostPublication {
        $videoUrl = $post->temporaryVideoPublicUrl();
        if ($videoUrl === null) {
            throw new RuntimeException('No video URL available for Facebook Reel.');
        }

        // Step 1: Start Reel upload session
        $start = Http::timeout(20)
            ->withToken($token)
            ->acceptJson()
            ->post("https://graph.facebook.com/{$version}/{$pageId}/video_reels", [
                'upload_phase' => 'start',
            ]);

        if (! $start->successful()) {
            throw new RuntimeException((string) ($start->json('error.message') ?: 'Facebook Reel start failed (HTTP '.$start->status().').'));
        }

        $videoId = (string) ($start->json('video_id') ?? '');
        if ($videoId === '') {
            throw new RuntimeException('Facebook Reel start did not return a video_id.');
        }

        // Step 2: Upload via hosted URL
        $upload = Http::timeout(60)
            ->withHeaders([
                'Authorization' => 'OAuth '.$token,
                'file_url' => $videoUrl,
            ])
            ->post("https://rupload.facebook.com/video-upload/{$version}/{$videoId}");

        if (! $upload->successful()) {
            throw new RuntimeException((string) ($upload->json('error.message') ?: 'Facebook Reel upload failed (HTTP '.$upload->status().').'));
        }

        // Step 3: Finish and publish Reel
        $finish = Http::timeout(30)
            ->withToken($token)
            ->acceptJson()
            ->post("https://graph.facebook.com/{$version}/{$pageId}/video_reels", [
                'upload_phase' => 'finish',
                'video_id' => $videoId,
                'video_state' => 'PUBLISHED',
                'description' => $message,
            ]);

        if (! $finish->successful()) {
            throw new RuntimeException((string) ($finish->json('error.message') ?: 'Facebook Reel publish failed (HTTP '.$finish->status().').'));
        }

        $publication->fill([
            'status' => SocialPostPublication::STATUS_SUCCESS,
            'external_id' => $videoId,
            'external_url' => 'https://www.facebook.com/reel/'.$videoId,
            'published_at' => now(),
            'error' => null,
        ]);
        $publication->save();

        return $publication;
    }

    private function publishInstagramReel(
        SocialPost $post,
        SocialPostPublication $publication,
        string $token,
        string $igAccountId,
        string $version,
    ): SocialPostPublication {
        $videoUrl = $post->temporaryVideoPublicUrl();
        if ($videoUrl === null) {
            throw new RuntimeException('No video URL available for Instagram Reel.');
        }

        $create = Http::timeout(30)
            ->withToken($token)
            ->acceptJson()
            ->post("https://graph.facebook.com/{$version}/{$igAccountId}/media", [
                'media_type' => 'REELS',
                'video_url' => $videoUrl,
                'caption' => trim((string) $post->body),
                'share_to_feed' => true,
            ]);

        if (! $create->successful()) {
            throw new RuntimeException((string) ($create->json('error.message') ?: 'Instagram Reel container failed (HTTP '.$create->status().').'));
        }

        $creationId = (string) ($create->json('id') ?? '');
        if ($creationId === '') {
            throw new RuntimeException('Instagram Reel container did not return an id.');
        }

        $publish = Http::timeout(30)
            ->withToken($token)
            ->acceptJson()
            ->post("https://graph.facebook.com/{$version}/{$igAccountId}/media_publish", [
                'creation_id' => $creationId,
            ]);

        if (! $publish->successful()) {
            throw new RuntimeException((string) ($publish->json('error.message') ?: 'Instagram Reel publish failed (HTTP '.$publish->status().').'));
        }

        $mediaId = (string) ($publish->json('id') ?? '');
        $permalink = null;
        if ($mediaId !== '') {
            $meta = Http::timeout(15)
                ->withToken($token)
                ->acceptJson()
                ->get("https://graph.facebook.com/{$version}/{$mediaId}", [
                    'fields' => 'permalink',
                ]);
            if ($meta->successful()) {
                $p = $meta->json('permalink');
                $permalink = is_string($p) && $p !== '' ? $p : null;
            }
        }

        $publication->fill([
            'status' => SocialPostPublication::STATUS_SUCCESS,
            'external_id' => $mediaId !== '' ? $mediaId : $creationId,
            'external_url' => $permalink,
            'published_at' => now(),
            'error' => null,
        ]);
        $publication->save();

        return $publication;
    }

    /**
     * Save permanent social video URL onto the post & linked products, then delete
     * the temporary local MP4 once all attempted channels succeed so hosting stays light.
     *
     * @param  array<string, SocialPostPublication>  $results
     */
    public function finalizeVideoAfterPublish(SocialPost $post, array $results): void
    {
        if (! $post->hasVideo() || $results === []) {
            return;
        }

        $allSucceeded = true;
        $bestUrl = null;

        foreach ($results as $pub) {
            if ($pub->status !== SocialPostPublication::STATUS_SUCCESS) {
                $allSucceeded = false;
            } elseif ($bestUrl === null && is_string($pub->external_url) && trim($pub->external_url) !== '') {
                $bestUrl = trim($pub->external_url);
            }
        }

        if ($bestUrl !== null) {
            $post->forceFill(['video_url' => $bestUrl])->save();

            $post->loadMissing('products');
            foreach ($post->products as $product) {
                if (trim((string) ($product->video_url ?? '')) === '') {
                    $product->forceFill(['video_url' => $bestUrl])->save();
                }
            }
        }

        if ($allSucceeded && is_string($post->video_path) && $post->video_path !== '') {
            $absolute = public_path(ltrim($post->video_path, '/'));
            if (is_file($absolute)) {
                @unlink($absolute);
            }
            $post->forceFill(['video_path' => null])->save();
        }
    }
}
