<?php

namespace App\Services\Admin;

use App\Models\Product;
use App\Support\ProductDescriptionHtml;
use RuntimeException;

/**
 * Generate English + Bangla HTML product descriptions from the primary catalog image via Gemini.
 */
class ProductDescriptionGenerator
{
    public function __construct(
        private readonly GeminiClient $gemini,
    ) {}

    /**
     * @return array{description: string, description_bn: string}
     */
    public function generate(Product $product): array
    {
        if (! $this->gemini->isConfigured()) {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        $image = $this->primaryImagePayload($product);

        if ($image === null) {
            throw new RuntimeException('Add a product image before generating descriptions.');
        }

        $name = trim((string) $product->name);
        $category = trim((string) ($product->category?->name ?? ''));
        $price = number_format((float) $product->price, 0);

        $system = <<<'PROMPT'
You write catalog copy for Sundoritoma (Bangla brand name: "সুন্দরিতমা"), a Bangladeshi jewelry e-commerce store.
Return ONLY valid JSON with keys "description" (English) and "description_bn" (Bangla).
Each value must be HTML using only simple tags: p, ul, ol, li, strong, em, br.
In Bangla, ALWAYS spell the brand name strictly as "সুন্দরিতমা" (never "সুন্দরীতমা" or any other variant).
Do not invent fake certifications, metals, gemstones, or dimensions you cannot see.
Describe what is visible in the photo: style, color, craftsmanship, and how it may be worn.
Keep each language to 2–4 short paragraphs or a short intro plus a bullet list.
Tone: warm, elegant, retail-friendly. No markdown fences.
PROMPT;

        $user = "Product name: {$name}\n"
            .'Category: '.($category !== '' ? $category : 'Jewelry')."\n"
            ."Catalog price (BDT): ৳{$price}\n"
            .'Write matching English and Bangla storefront descriptions from the product photo.';

        $json = $this->gemini->generateJsonFromParts($system, [
            ['text' => $user],
            [
                'inline_data' => [
                    'mime_type' => $image['mime'],
                    'data' => $image['base64'],
                ],
            ],
        ], [
            'temperature' => 0.4,
        ]);

        $en = $this->sanitizeHtml((string) ($json['description'] ?? $json['description_en'] ?? ''));
        $bn = $this->sanitizeHtml((string) ($json['description_bn'] ?? $json['description_bangla'] ?? ''));
        $bn = str_replace(
            ['সুন্দরীতমা', 'সুন্দোরিতমা', 'সুন্দরীতোমা', 'সুন্দরিতোমা'],
            'সুন্দরিতমা',
            $bn,
        );

        if ($en === '' && $bn === '') {
            throw new RuntimeException('Gemini returned empty descriptions.');
        }

        return [
            'description' => $en,
            'description_bn' => $bn,
        ];
    }

    /**
     * Generate SEO meta_title, meta_description, and optionally English + Bangla HTML descriptions.
     *
     * @return array{meta_title: string, meta_description: string, description: string, description_bn: string}
     */
    public function generateSeoBundle(Product $product, bool $includeDescriptions = true): array
    {
        if (! $this->gemini->isConfigured()) {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        $name = trim((string) $product->name);
        $category = trim((string) ($product->category?->name ?? ''));
        $price = number_format((float) $product->price, 0);
        $existingEn = trim(strip_tags((string) ($product->description ?? '')));
        $existingBn = trim(strip_tags((string) ($product->description_bn ?? '')));

        $keysInstruction = $includeDescriptions
            ? 'Return ONLY valid JSON with keys "meta_title", "meta_description", "description" (English HTML), and "description_bn" (Bangla HTML).'
            : 'Return ONLY valid JSON with keys "meta_title" and "meta_description".';

        $system = <<<PROMPT
You are an SEO copywriter for Sundoritoma (Bangla brand name: "সুন্দরিতমা"), a Bangladeshi jewelry e-commerce store delivering nationwide with Cash on Delivery.
{$keysInstruction}
Rules:
- "meta_title": 45–60 characters max. Include the product name, relevant BD jewelry keyword (Bangla or English), and "| Sundoritoma".
- "meta_description": 120–155 characters max. Natural, click-worthy copy mentioning price (৳{$price}) and Cash on Delivery across Bangladesh. Plain text only (no HTML).
- For "description" and "description_bn" (when requested): use only simple HTML tags: p, ul, ol, li, strong, em, br. Keep each to 2–3 short paragraphs or intro + bullet list.
- In Bangla, ALWAYS spell the brand name strictly as "সুন্দরিতমা" (never "সুন্দরীতমা" or any other variant).
- Do not invent fake certifications, metals, gemstones, or dimensions. No markdown fences.
PROMPT;

        $userLines = [
            "Product name: {$name}",
            'Category: '.($category !== '' ? $category : 'Jewelry'),
            "Price (BDT): ৳{$price}",
        ];
        if ($existingEn !== '') {
            $userLines[] = 'Existing English context: '.mb_substr($existingEn, 0, 400);
        }
        if ($existingBn !== '') {
            $userLines[] = 'Existing Bangla context: '.mb_substr($existingBn, 0, 400);
        }
        $userLines[] = $includeDescriptions
            ? 'Generate SEO meta_title, meta_description, and matching English + Bangla descriptions.'
            : 'Generate SEO meta_title and meta_description.';

        $parts = [['text' => implode("\n", $userLines)]];

        try {
            $image = $this->primaryImagePayload($product);
            if ($image !== null) {
                $parts[] = [
                    'inline_data' => [
                        'mime_type' => $image['mime'],
                        'data' => $image['base64'],
                    ],
                ];
            }
        } catch (RuntimeException) {
            // Fall back to text-only SEO generation if image is oversized/unreadable.
        }

        $json = $this->gemini->generateJsonFromParts($system, $parts, [
            'temperature' => 0.35,
        ]);

        $metaTitle = $this->normalizeBrandSpelling(trim(strip_tags((string) ($json['meta_title'] ?? ''))));
        $metaDescription = $this->normalizeBrandSpelling(trim(strip_tags((string) ($json['meta_description'] ?? ''))));

        $metaTitle = mb_substr($metaTitle, 0, 160);
        $metaDescription = mb_substr($metaDescription, 0, 255);

        $en = $includeDescriptions
            ? $this->sanitizeHtml((string) ($json['description'] ?? $json['description_en'] ?? ''))
            : '';
        $bn = $includeDescriptions
            ? $this->normalizeBrandSpelling($this->sanitizeHtml((string) ($json['description_bn'] ?? $json['description_bangla'] ?? '')))
            : '';

        if ($metaTitle === '' && $metaDescription === '' && $en === '' && $bn === '') {
            throw new RuntimeException('Gemini returned empty SEO data.');
        }

        return [
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
            'description' => $en,
            'description_bn' => $bn,
        ];
    }

    private function normalizeBrandSpelling(string $text): string
    {
        return str_replace(
            ['সুন্দরীতমা', 'সুন্দোরিতমা', 'সুন্দরীতোমা', 'সুন্দরিতোমা'],
            'সুন্দরিতমা',
            $text,
        );
    }

    /**
     * @return array{mime: string, base64: string}|null
     */
    private function primaryImagePayload(Product $product): ?array
    {
        $path = $product->primaryImagePath();

        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $absolute = $this->resolveAbsoluteImagePath($path);

        if ($absolute === null) {
            return null;
        }

        $bytes = @file_get_contents($absolute);

        if ($bytes === false || $bytes === '') {
            return null;
        }

        if (strlen($bytes) > 8 * 1024 * 1024) {
            throw new RuntimeException('Primary product image is larger than 8 MB.');
        }

        $mime = mime_content_type($absolute) ?: 'image/jpeg';

        if (! in_array($mime, ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'], true)) {
            $mime = 'image/jpeg';
        }

        return [
            'mime' => $mime === 'image/jpg' ? 'image/jpeg' : $mime,
            'base64' => base64_encode($bytes),
        ];
    }

    private function resolveAbsoluteImagePath(string $path): ?string
    {
        $relative = ltrim(str_replace('\\', '/', $path), '/');
        $candidates = [$relative];

        if (preg_match('/^(.*?)(_(?:lg|md|sm|xs))?\.jpe?g$/i', $relative, $matches) === 1) {
            $base = $matches[1];
            foreach (['md', 'lg', 'sm', 'xs'] as $variant) {
                $candidates[] = $base.'_'.$variant.'.jpg';
            }
        }

        foreach (array_unique($candidates) as $candidate) {
            $absolute = public_path($candidate);

            if (is_file($absolute) && is_readable($absolute)) {
                return $absolute;
            }
        }

        return null;
    }

    public function sanitizeHtml(string $html): string
    {
        return ProductDescriptionHtml::sanitize($html);
    }
}
