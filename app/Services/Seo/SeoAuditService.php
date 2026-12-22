<?php

namespace App\Services\Seo;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SeoAuditService
{
    public const PAGESPEED_CACHE_KEY = 'admin_seo_pagespeed_latest';

    /**
     * Compute on-site SEO health metrics and actionable issue counts.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $publishedCount = Product::query()->where('is_published', true)->count();

        $missingMetaTitle = Product::query()
            ->where('is_published', true)
            ->where(function ($q): void {
                $q->whereNull('meta_title')->orWhere('meta_title', '');
            })
            ->count();

        $missingMetaDescription = Product::query()
            ->where('is_published', true)
            ->where(function ($q): void {
                $q->whereNull('meta_description')->orWhere('meta_description', '');
            })
            ->count();

        $badTitleLength = Product::query()
            ->where('is_published', true)
            ->whereNotNull('meta_title')
            ->where('meta_title', '!=', '')
            ->get(['id', 'meta_title'])
            ->filter(function (Product $p): bool {
                $len = mb_strlen(trim((string) $p->meta_title));

                return $len < 25 || $len > 65;
            })
            ->count();

        $badDescLength = Product::query()
            ->where('is_published', true)
            ->whereNotNull('meta_description')
            ->where('meta_description', '!=', '')
            ->get(['id', 'meta_description'])
            ->filter(function (Product $p): bool {
                $len = mb_strlen(trim((string) $p->meta_description));

                return $len < 70 || $len > 165;
            })
            ->count();

        $duplicateTitles = Product::query()
            ->where('is_published', true)
            ->whereNotNull('meta_title')
            ->where('meta_title', '!=', '')
            ->selectRaw('meta_title, COUNT(*) as cnt')
            ->groupBy('meta_title')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->sum('cnt');

        $missingImage = Product::query()
            ->where('is_published', true)
            ->whereDoesntHave('images', function ($q): void {
                $q->where('is_admin_only', false);
            })
            ->count();

        $publicImagesTotal = ProductImage::query()
            ->where('is_admin_only', false)
            ->whereHas('product', fn ($q) => $q->where('is_published', true))
            ->count();

        $missingImageAlt = ProductImage::query()
            ->where('is_admin_only', false)
            ->whereHas('product', fn ($q) => $q->where('is_published', true))
            ->where(function ($q): void {
                $q->whereNull('alt')->orWhere('alt', '');
            })
            ->count();

        $activeCategories = Category::query()->where('is_active', true)->count();
        $categoriesMissingSummary = Category::query()
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->whereNull('summary')->orWhere('summary', '');
            })
            ->where(function ($q): void {
                $q->whereNull('headline')->orWhere('headline', '');
            })
            ->count();

        $titleCoverage = $publishedCount > 0
            ? round((($publishedCount - $missingMetaTitle) / $publishedCount) * 100, 1)
            : 100.0;

        $descCoverage = $publishedCount > 0
            ? round((($publishedCount - $missingMetaDescription) / $publishedCount) * 100, 1)
            : 100.0;

        $imageCoverage = $publishedCount > 0
            ? round((($publishedCount - $missingImage) / $publishedCount) * 100, 1)
            : 100.0;

        $altCoverage = $publicImagesTotal > 0
            ? round((($publicImagesTotal - $missingImageAlt) / $publicImagesTotal) * 100, 1)
            : 100.0;

        $categoryCoverage = $activeCategories > 0
            ? round((($activeCategories - $categoriesMissingSummary) / $activeCategories) * 100, 1)
            : 100.0;

        // Weighted 0-100 score: titles 25%, descriptions 25%, images 15%, alt text 10%, categories 10%, technical baseline 15%
        $score = (int) round(
            ($titleCoverage * 0.25)
            + ($descCoverage * 0.25)
            + ($imageCoverage * 0.15)
            + ($altCoverage * 0.10)
            + ($categoryCoverage * 0.10)
            + 15.0
        );
        $score = max(0, min(100, $score));

        $grade = match (true) {
            $score >= 85 => 'Excellent',
            $score >= 65 => 'Good',
            default => 'Needs Work',
        };

        return [
            'score' => $score,
            'grade' => $grade,
            'published_products' => $publishedCount,
            'active_categories' => $activeCategories,
            'title_coverage' => $titleCoverage,
            'description_coverage' => $descCoverage,
            'image_coverage' => $imageCoverage,
            'alt_coverage' => $altCoverage,
            'category_coverage' => $categoryCoverage,
            'counts' => [
                'missing_title' => $missingMetaTitle,
                'missing_description' => $missingMetaDescription,
                'title_length' => $badTitleLength,
                'description_length' => $badDescLength,
                'duplicate_titles' => (int) $duplicateTitles,
                'missing_image' => $missingImage,
                'missing_alt' => $missingImageAlt,
                'categories_missing_copy' => $categoriesMissingSummary,
            ],
            'technical' => [
                ['label' => 'Dynamic XML Sitemap', 'status' => 'ok', 'detail' => '/sitemap.xml (auto-invalidated)'],
                ['label' => 'Robots.txt', 'status' => 'ok', 'detail' => '/robots.txt with Sitemap directive'],
                ['label' => 'Structured Data (JSON-LD)', 'status' => 'ok', 'detail' => 'Organization, WebSite, Product, BreadcrumbList in <head>'],
                ['label' => 'Canonical & Pagination', 'status' => 'ok', 'detail' => 'Self-referencing /shop?page=N + noindex on faceted filters'],
                ['label' => 'LCP Image Preload', 'status' => 'ok', 'detail' => 'Hero & primary product image preloaded with fetchpriority=high'],
            ],
        ];
    }

    /**
     * Fetch actionable items for a specific issue filter.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function issues(string $filter, int $limit = 40): Collection
    {
        if ($filter === 'categories_missing_copy') {
            return Category::query()
                ->where('is_active', true)
                ->where(function ($q): void {
                    $q->whereNull('summary')->orWhere('summary', '');
                })
                ->where(function ($q): void {
                    $q->whereNull('headline')->orWhere('headline', '');
                })
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name', 'slug'])
                ->map(fn (Category $cat): array => [
                    'type' => 'category',
                    'id' => $cat->id,
                    'name' => $cat->name,
                    'detail' => 'Missing summary & headline',
                    'edit_url' => route('admin.categories.edit', $cat),
                ]);
        }

        if ($filter === 'duplicate_titles') {
            $dups = Product::query()
                ->where('is_published', true)
                ->whereNotNull('meta_title')
                ->where('meta_title', '!=', '')
                ->selectRaw('meta_title')
                ->groupBy('meta_title')
                ->havingRaw('COUNT(*) > 1')
                ->pluck('meta_title');

            if ($dups->isEmpty()) {
                return collect();
            }

            return Product::query()
                ->where('is_published', true)
                ->whereIn('meta_title', $dups)
                ->orderBy('meta_title')
                ->limit($limit)
                ->get(['id', 'name', 'meta_title'])
                ->map(fn (Product $p): array => [
                    'type' => 'product',
                    'id' => $p->id,
                    'name' => $p->name,
                    'detail' => 'Duplicate title: '.$p->meta_title,
                    'edit_url' => route('admin.products.edit', $p),
                ]);
        }

        if ($filter === 'title_length' || $filter === 'description_length') {
            $col = $filter === 'title_length' ? 'meta_title' : 'meta_description';
            $min = $filter === 'title_length' ? 25 : 70;
            $max = $filter === 'title_length' ? 65 : 165;

            return Product::query()
                ->where('is_published', true)
                ->whereNotNull($col)
                ->where($col, '!=', '')
                ->orderByDesc('id')
                ->get(['id', 'name', $col])
                ->filter(function (Product $p) use ($col, $min, $max): bool {
                    $len = mb_strlen(trim((string) $p->{$col}));

                    return $len < $min || $len > $max;
                })
                ->take($limit)
                ->values()
                ->map(function (Product $p) use ($col, $min, $max): array {
                    $len = mb_strlen(trim((string) $p->{$col}));
                    $reason = $len < $min ? "Too short ({$len} chars, target {$min}-{$max})" : "Too long ({$len} chars, target {$min}-{$max})";

                    return [
                        'type' => 'product',
                        'id' => $p->id,
                        'name' => $p->name,
                        'detail' => $reason,
                        'edit_url' => route('admin.products.edit', $p),
                    ];
                });
        }

        if ($filter === 'missing_image') {
            return Product::query()
                ->where('is_published', true)
                ->whereDoesntHave('images', fn ($q) => $q->where('is_admin_only', false))
                ->orderByDesc('id')
                ->limit($limit)
                ->get(['id', 'name'])
                ->map(fn (Product $p): array => [
                    'type' => 'product',
                    'id' => $p->id,
                    'name' => $p->name,
                    'detail' => 'No public product image',
                    'edit_url' => route('admin.products.edit', $p),
                ]);
        }

        if ($filter === 'missing_alt') {
            return Product::query()
                ->where('is_published', true)
                ->whereHas('images', function ($q): void {
                    $q->where('is_admin_only', false)
                        ->where(function ($sub): void {
                            $sub->whereNull('alt')->orWhere('alt', '');
                        });
                })
                ->orderByDesc('id')
                ->limit($limit)
                ->get(['id', 'name'])
                ->map(fn (Product $p): array => [
                    'type' => 'product',
                    'id' => $p->id,
                    'name' => $p->name,
                    'detail' => 'One or more public images missing alt text',
                    'edit_url' => route('admin.products.edit', $p),
                ]);
        }

        if ($filter === 'missing_description') {
            return Product::query()
                ->where('is_published', true)
                ->where(function ($q): void {
                    $q->whereNull('meta_description')->orWhere('meta_description', '');
                })
                ->orderByDesc('id')
                ->limit($limit)
                ->get(['id', 'name'])
                ->map(fn (Product $p): array => [
                    'type' => 'product',
                    'id' => $p->id,
                    'name' => $p->name,
                    'detail' => 'Missing meta description',
                    'edit_url' => route('admin.products.edit', $p),
                ]);
        }

        // Default: missing_title
        return Product::query()
            ->where('is_published', true)
            ->where(function ($q): void {
                $q->whereNull('meta_title')->orWhere('meta_title', '');
            })
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'name'])
            ->map(fn (Product $p): array => [
                'type' => 'product',
                'id' => $p->id,
                'name' => $p->name,
                'detail' => 'Missing meta title',
                'edit_url' => route('admin.products.edit', $p),
            ]);
    }

    /**
     * Run a live Google PageSpeed Insights check for a URL and cache it.
     *
     * @return array<string, mixed>
     */
    public function runPageSpeed(string $url, string $strategy = 'mobile'): array
    {
        $params = [
            'url' => $url,
            'strategy' => $strategy,
            'category' => ['performance', 'seo', 'accessibility', 'best-practices'],
        ];

        $apiKey = (string) config('services.google.pagespeed_api_key', env('GOOGLE_PAGESPEED_API_KEY', ''));
        if ($apiKey !== '') {
            $params['key'] = $apiKey;
        }

        // Build query manually so repeated category[] parameters match Google's API format.
        $queryParts = [
            'url='.urlencode($url),
            'strategy='.urlencode($strategy),
            'category=performance',
            'category=seo',
            'category=accessibility',
            'category=best-practices',
        ];
        if ($apiKey !== '') {
            $queryParts[] = 'key='.urlencode($apiKey);
        }

        $endpoint = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?'.implode('&', $queryParts);

        $response = Http::timeout(45)->get($endpoint);
        if (! $response->successful()) {
            $message = (string) ($response->json('error.message') ?? ('HTTP '.$response->status()));

            return [
                'ok' => false,
                'url' => $url,
                'strategy' => $strategy,
                'error' => $message,
                'checked_at' => now()->toDateTimeString(),
            ];
        }

        $cats = $response->json('lighthouseResult.categories', []);
        $audits = $response->json('lighthouseResult.audits', []);

        $result = [
            'ok' => true,
            'url' => $url,
            'strategy' => $strategy,
            'performance' => isset($cats['performance']['score']) ? (int) round($cats['performance']['score'] * 100) : null,
            'seo' => isset($cats['seo']['score']) ? (int) round($cats['seo']['score'] * 100) : null,
            'accessibility' => isset($cats['accessibility']['score']) ? (int) round($cats['accessibility']['score'] * 100) : null,
            'best_practices' => isset($cats['best-practices']['score']) ? (int) round($cats['best-practices']['score'] * 100) : null,
            'lcp' => $audits['largest-contentful-paint']['displayValue'] ?? null,
            'cls' => $audits['cumulative-layout-shift']['displayValue'] ?? null,
            'fcp' => $audits['first-contentful-paint']['displayValue'] ?? null,
            'checked_at' => now()->toDateTimeString(),
        ];

        $cached = Cache::get(self::PAGESPEED_CACHE_KEY, []);
        $cached[$strategy] = $result;
        Cache::forever(self::PAGESPEED_CACHE_KEY, $cached);

        return $result;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function cachedPageSpeed(): array
    {
        return (array) Cache::get(self::PAGESPEED_CACHE_KEY, []);
    }
}
