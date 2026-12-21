<?php

namespace App\Services\Admin;

use App\Models\Product;
use RuntimeException;

class ProductSeoGenerator
{
    public function __construct(
        private GeminiClient $gemini,
    ) {}

    public function isConfigured(): bool
    {
        return $this->gemini->isConfigured();
    }

    /**
     * @return array{meta_title: string, meta_description: string}
     */
    public function generate(Product $product): array
    {
        $product->loadMissing(['category:id,name', 'tags:id,name']);

        $tagNames = $product->tags->pluck('name')->filter()->implode(', ');
        $desc = trim(strip_tags((string) ($product->description_bn ?: $product->description ?: '')));
        if (mb_strlen($desc) > 400) {
            $desc = mb_substr($desc, 0, 400).'…';
        }

        $systemPrompt = implode("\n", [
            'You are an SEO copywriter for Sundoritoma (সুন্দরিতমা), a Bangladeshi traditional & handcrafted jewelry online store.',
            'Write a crisp, high-CTR SEO title and SEO meta description for the given product.',
            'Rules:',
            '- Match the primary language of the product name (if Bangla, write natural polite Bangla; if English, write crisp English).',
            '- meta_title: 40–60 characters max. Include product name, key attribute/category if helpful, and brand "সুন্দরিতমা" (for Bangla) or "Sundoritoma" (for English). No clickbait or ALL CAPS.',
            '- meta_description: 120–155 characters max. Highlight the design, material/tags if given, price if > 0, and cash-on-delivery / Bangladesh delivery naturally.',
            '- Do NOT invent materials, stones, or guarantees not mentioned in the product details.',
            '- Return strict JSON with keys "meta_title" and "meta_description".',
        ]);

        $lines = [
            'Product name: '.trim((string) $product->name),
            'Category: '.($product->category?->name ?: 'Jewelry'),
        ];

        if ((float) $product->price > 0) {
            $lines[] = 'Price: ৳'.number_format((float) $product->price, 0).($product->price_unit ? '/'.$product->price_unit : '');
        }
        if ($tagNames !== '') {
            $lines[] = 'Tags/attributes: '.$tagNames;
        }
        if ($desc !== '') {
            $lines[] = 'Description: '.$desc;
        }
        if (trim((string) ($product->meta_title ?? '')) !== '') {
            $lines[] = 'Current SEO title (re-phrase to improve): '.trim((string) $product->meta_title);
        }
        if (trim((string) ($product->meta_description ?? '')) !== '') {
            $lines[] = 'Current SEO description (re-phrase to improve): '.trim((string) $product->meta_description);
        }

        $result = $this->gemini->generateJson($systemPrompt, implode("\n", $lines), [
            'temperature' => 0.4,
            'maxOutputTokens' => 256,
        ]);

        $title = trim((string) ($result['meta_title'] ?? ''));
        $description = trim((string) ($result['meta_description'] ?? ''));

        if ($title === '' && $description === '') {
            throw new RuntimeException('Gemini returned empty SEO fields.');
        }

        return [
            'meta_title' => mb_substr($title, 0, 255),
            'meta_description' => mb_substr($description, 0, 500),
        ];
    }
}
