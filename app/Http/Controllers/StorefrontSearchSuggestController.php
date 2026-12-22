<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\StorefrontAssets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontSearchSuggestController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['items' => []]);
        }

        $products = Product::query()
            ->with(['category:id,name', 'listingImage'])
            ->published()
            ->searchTerm($q)
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $items = $products->map(static function (Product $product): array {
            $path = $product->listingImage?->path;
            $thumb = $path ? (StorefrontAssets::mediumUrl($path) ?? StorefrontAssets::url($path)) : null;

            return [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'category' => (string) ($product->category?->name ?? ''),
                'price' => '৳'.number_format((float) $product->price, 0),
                'url' => route('product.show', $product),
                'thumb' => $thumb,
            ];
        })->values()->all();

        return response()->json(['items' => $items]);
    }
}
