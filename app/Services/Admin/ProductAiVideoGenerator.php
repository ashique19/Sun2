<?php

namespace App\Services\Admin;

use App\Models\Product;
use Illuminate\Support\Facades\File;
use RuntimeException;

class ProductAiVideoGenerator
{
    public const DEFAULT_PROMPT = 'Keep the jewelry design, shape, color tone, stones, pearls, and engravings 100% identical to the input image. Do not add, remove, or alter any detail of the product. Only add very subtle, smooth studio camera movement and gentle natural light reflections to showcase the craftsmanship.';

    public function __construct(
        private GeminiClient $gemini,
    ) {}

    public function isConfigured(): bool
    {
        return $this->gemini->isConfigured();
    }

    public function defaultPromptForProduct(Product $product): string
    {
        $categoryPrompt = trim((string) ($product->category?->video_prompt ?? ''));

        return $categoryPrompt !== '' ? $categoryPrompt : self::DEFAULT_PROMPT;
    }

    /**
     * @return array{operation: string, model: string, api_key_index: int}
     */
    public function startForProduct(Product $product, ?string $promptOverride = null): array
    {
        $source = $this->resolvePrimaryImage($product);
        $prompt = trim((string) ($promptOverride ?? ''));
        if ($prompt === '') {
            $prompt = $this->defaultPromptForProduct($product);
        }

        return $this->gemini->startVideoGeneration($prompt, $source['bytes'], $source['mime']);
    }

    /**
     * @return array{done: bool, video_path: ?string, error: ?string}
     */
    public function pollAndSave(Product $product, string $operation, int $apiKeyIndex = 0): array
    {
        $result = $this->gemini->pollVideoOperation($operation, $apiKeyIndex);

        if (! $result['done']) {
            return [
                'done' => false,
                'video_path' => null,
                'error' => null,
            ];
        }

        if ($result['error'] !== null) {
            return [
                'done' => true,
                'video_path' => null,
                'error' => $result['error'],
            ];
        }

        $bytes = $result['video_bytes'];
        if ($bytes === null && $result['video_uri'] !== null) {
            $bytes = $this->gemini->downloadVideoBytes($result['video_uri'], $apiKeyIndex);
        }

        if (! is_string($bytes) || $bytes === '') {
            return [
                'done' => true,
                'video_path' => null,
                'error' => 'Gemini returned an empty video file.',
            ];
        }

        $relativePath = $this->saveVideoBytes($product, $bytes);

        return [
            'done' => true,
            'video_path' => $relativePath,
            'error' => null,
        ];
    }

    public function deleteVideo(Product $product): void
    {
        $existing = trim((string) ($product->video_path ?? ''));
        if ($existing !== '') {
            $absolute = public_path(ltrim($existing, '/'));
            if (is_file($absolute)) {
                @unlink($absolute);
            }
        }

        $product->forceFill(['video_path' => null])->save();
    }

    /**
     * @return array{bytes: string, mime: string}
     */
    private function resolvePrimaryImage(Product $product): array
    {
        $product->loadMissing('images', 'category');
        $primary = $product->catalogImagesExcludingPriced()->first();
        if (! $primary) {
            throw new RuntimeException('Product has no catalog image to animate.');
        }

        $relative = ltrim(str_replace('\\', '/', (string) $primary->path), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            throw new RuntimeException('Invalid product image path.');
        }

        $absolute = public_path($relative);
        if (! is_file($absolute)) {
            throw new RuntimeException('Product image file is missing on disk.');
        }

        $bytes = file_get_contents($absolute);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('Could not read product image file.');
        }

        $mime = mime_content_type($absolute) ?: 'image/jpeg';

        return [
            'bytes' => $bytes,
            'mime' => $mime,
        ];
    }

    private function saveVideoBytes(Product $product, string $bytes): string
    {
        $dir = public_path('video/products/'.$product->id);
        File::ensureDirectoryExists($dir);

        $old = trim((string) ($product->video_path ?? ''));
        if ($old !== '') {
            $oldAbsolute = public_path(ltrim($old, '/'));
            if (is_file($oldAbsolute)) {
                @unlink($oldAbsolute);
            }
        }

        $filename = 'clip_'.now()->format('YmdHis').'_'.substr(sha1($bytes), 0, 8).'.mp4';
        $absolute = $dir.DIRECTORY_SEPARATOR.$filename;
        File::put($absolute, $bytes);

        $relativePath = '/video/products/'.$product->id.'/'.$filename;
        $product->forceFill(['video_path' => $relativePath])->save();

        return $relativePath;
    }
}
