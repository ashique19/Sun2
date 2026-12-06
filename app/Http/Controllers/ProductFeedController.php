<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\ProductDescriptionHtml;
use App\Support\Seo;
use App\Support\StorefrontAssets;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use XMLWriter;

class ProductFeedController extends Controller
{
    public function googleMerchant(): Response
    {
        return $this->feedResponse('product_feed:google_merchant', 'Sundoritoma — Google Merchant Catalog');
    }

    public function metaCatalog(): Response
    {
        return $this->feedResponse('product_feed:meta_catalog', 'Sundoritoma — Meta Commerce Catalog');
    }

    private function feedResponse(string $cacheKey, string $channelTitle): Response
    {
        $xml = Cache::remember($cacheKey, now()->addMinutes(15), fn (): string => $this->buildXml($channelTitle));

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }

    private function buildXml(string $channelTitle): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('rss');
        $writer->writeAttribute('version', '2.0');
        $writer->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');

        $writer->startElement('channel');
        $writer->writeElement('title', $channelTitle);
        $writer->writeElement('link', url('/'));
        $writer->writeElement('description', (string) config('seo.default_description', 'Sundoritoma online jewelry store in Bangladesh.'));

        Product::query()
            ->published()
            ->where('stock_quantity', '>', 0)
            ->with(['category:id,name,slug', 'images' => fn ($q) => $q->where('is_admin_only', false)->orderBy('sort_order')])
            ->orderBy('id')
            ->chunkById(250, function ($products) use ($writer): void {
                foreach ($products as $product) {
                    $imagePath = $product->primaryImagePath();
                    $imageUrl = $imagePath
                        ? (StorefrontAssets::largestAvailableUrl($imagePath) ?? StorefrontAssets::url($imagePath))
                        : null;

                    if (! $imageUrl) {
                        continue;
                    }

                    $description = Seo::description(
                        $product->meta_description ?: ProductDescriptionHtml::forStorefront($product),
                        $product->name.' — handmade & traditional jewelry from Sundoritoma Bangladesh.',
                    );

                    $price = (float) $product->price;
                    $compareAt = (float) ($product->compare_at_price ?? 0);

                    $writer->startElement('item');
                    $writer->writeElement('g:id', (string) $product->id);
                    $writer->writeElement('g:title', mb_substr((string) $product->name, 0, 150));
                    $writer->writeElement('g:description', $description);
                    $writer->writeElement('g:link', route('product.show', $product));
                    $writer->writeElement('g:image_link', Seo::absoluteUrl($imageUrl));
                    $writer->writeElement('g:availability', 'in stock');
                    $writer->writeElement('g:condition', 'new');
                    $writer->writeElement('g:brand', (string) config('seo.site_name', 'Sundoritoma'));
                    $writer->writeElement('g:google_product_category', 'Apparel & Accessories > Jewelry');

                    if ($product->category?->name) {
                        $writer->writeElement('g:product_type', $product->category->name);
                    }

                    if ($compareAt > $price && $price > 0) {
                        $writer->writeElement('g:price', number_format($compareAt, 2, '.', '').' BDT');
                        $writer->writeElement('g:sale_price', number_format($price, 2, '.', '').' BDT');
                    } else {
                        $writer->writeElement('g:price', number_format($price, 2, '.', '').' BDT');
                    }

                    $writer->startElement('g:shipping');
                    $writer->writeElement('g:country', 'BD');
                    $writer->writeElement('g:service', 'Standard Delivery');
                    $writer->writeElement('g:price', '120.00 BDT');
                    $writer->endElement();

                    $writer->endElement();
                }
            });

        $writer->endElement(); // channel
        $writer->endElement(); // rss
        $writer->endDocument();

        return $writer->outputMemory();
    }
}
