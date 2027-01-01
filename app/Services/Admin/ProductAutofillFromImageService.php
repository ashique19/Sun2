<?php

namespace App\Services\Admin;

use App\Models\Category;
use App\Models\ProductTag;
use App\Support\ProductDescriptionHtml;
use RuntimeException;

/**
 * Autofill product details (name, category, tags, descriptions, SEO) from uploaded product photos via Gemini Vision.
 */
class ProductAutofillFromImageService
{
    public function __construct(
        private readonly GeminiClient $gemini,
    ) {}

    /**
     * @param  list<array{mime: string, base64: string}>  $images
     * @return array{
     *     name: string,
     *     category_id: ?int,
     *     price_unit: string,
     *     tag_ids: list<int>,
     *     description: string,
     *     description_bn: string,
     *     meta_title: string,
     *     meta_description: string,
     * }
     */
    public function autofill(array $images): array
    {
        if (! $this->gemini->isConfigured()) {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        $images = array_slice($images, 0, 3);
        if ($images === []) {
            throw new RuntimeException('Add at least one product photo before autofilling.');
        }

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        $tags = ProductTag::query()
            ->orderBy('group_key')
            ->orderBy('name')
            ->get(['id', 'name', 'group_key']);

        $categoryList = $categories->map(fn (Category $c): string => "{$c->id}: {$c->name}")->implode("\n");
        $tagList = $tags->map(fn (ProductTag $t): string => "{$t->id}: {$t->name} ({$t->group_key})")->implode("\n");

        $system = <<<'PROMPT'
You are a Bangladeshi jewelry catalog assistant for Sundoritoma (Bangla brand name: "সুন্দরিতমা").
Inspect the uploaded product photo(s) of a SINGLE jewelry product and return ONLY valid JSON with these exact keys:
- "name": concise, attractive Bangla product name (3-6 words, e.g. "পিতলের ঘুঙুর নূপুর", "অক্সিডাইজড ঝুমকা কানের দুল").
- "category_id": integer ID from the provided Categories list that best matches the jewelry type (or null if none fit).
- "price_unit": one of "পিস", "জোড়া", "সেট" (use "জোড়া" for anklets/nupur/earrings/bangles sold in pairs, "সেট" for necklace+earring sets, "পিস" otherwise).
- "tag_ids": array of integer IDs (up to 6) from the provided Tags list that clearly match what is visible in the photo (color, material, style, occasion). Never invent IDs.
- "description": English HTML product description (2-3 short paragraphs or intro + bullet list, only simple tags: p, ul, ol, li, strong, em, br).
- "description_bn": Bangla HTML product description (2-3 short paragraphs or intro + bullet list, only simple tags: p, ul, ol, li, strong, em, br). ALWAYS spell the brand strictly as "সুন্দরিতমা".
- "meta_title": concise SEO title in Bangla or English (max 65 chars, include "সুন্দরিতমা" or "Sundoritoma").
- "meta_description": concise SEO meta description in Bangla (max 155 chars).

Do not invent fake certifications, gemstones, or dimensions you cannot see. No markdown fences.
PROMPT;

        $parts = [
            [
                'text' => "Categories (id: name):\n".($categoryList !== '' ? $categoryList : '(none)')
                    ."\n\nTags (id: name (group)):\n".($tagList !== '' ? $tagList : '(none)')
                    ."\n\nAnalyze the product photo(s) and return the JSON.",
            ],
        ];

        foreach ($images as $image) {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $image['mime'],
                    'data' => $image['base64'],
                ],
            ];
        }

        $json = $this->gemini->generateJsonFromParts($system, $parts, [
            'temperature' => 0.35,
        ]);

        $validCategoryIds = $categories->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $categoryId = isset($json['category_id']) && is_numeric($json['category_id'])
            ? (int) $json['category_id']
            : null;
        if ($categoryId !== null && ! in_array($categoryId, $validCategoryIds, true)) {
            $categoryId = null;
        }

        $validTagIds = $tags->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $tagIds = [];
        if (is_array($json['tag_ids'] ?? null)) {
            foreach ($json['tag_ids'] as $rawId) {
                if (is_numeric($rawId) && in_array((int) $rawId, $validTagIds, true)) {
                    $tagIds[] = (int) $rawId;
                }
            }
        }
        $tagIds = array_values(array_unique($tagIds));

        $priceUnit = trim((string) ($json['price_unit'] ?? ''));
        if (! in_array($priceUnit, ['পিস', 'জোড়া', 'সেট'], true)) {
            $priceUnit = 'পিস';
        }

        return [
            'name' => trim((string) ($json['name'] ?? '')),
            'category_id' => $categoryId,
            'price_unit' => $priceUnit,
            'tag_ids' => $tagIds,
            'description' => ProductDescriptionHtml::sanitize((string) ($json['description'] ?? '')),
            'description_bn' => ProductDescriptionHtml::sanitize((string) ($json['description_bn'] ?? '')),
            'meta_title' => mb_substr(trim((string) ($json['meta_title'] ?? '')), 0, 70),
            'meta_description' => mb_substr(trim((string) ($json['meta_description'] ?? '')), 0, 165),
        ];
    }
}
