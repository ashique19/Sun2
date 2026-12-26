<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\ProductReview;
use App\Services\Storefront\CartService;
use App\Services\Storefront\WishlistService;
use App\Support\JsonLd;
use App\Support\ProductDescriptionHtml;
use App\Support\Seo;
use App\Support\StorefrontAssets;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class StorefrontProduct extends Component
{
    public Product $product;

    public int $quantity = 1;

    public int $activeImage = 0;

    public bool $isWishlisted = false;

    public int $reviewRating = 5;

    public string $reviewTitle = '';

    public string $reviewBody = '';

    public ?string $reviewMessage = null;

    public ?string $reviewError = null;

    public function mount(Product $product, WishlistService $wishlist): void
    {
        abort_unless($product->is_published, 404);

        $this->product = $product->load([
            'images' => fn ($q) => $q->where('is_admin_only', false)->orderBy('sort_order'),
            'category',
            'approvedReviews.user',
        ]);

        if (auth()->check()) {
            $this->isWishlisted = $wishlist->has(auth()->id(), $product->id);
        }
    }

    public function selectImage(int $index): void
    {
        $this->activeImage = $index;
    }

    public function addToCart(CartService $cart): void
    {
        if (! $this->product->isInStock()) {
            return;
        }

        $cart->add($this->product->id, $this->quantity);
        $this->dispatch('cart-updated');
        $this->dispatch('sun:track', [
            'event' => 'AddToCart',
            'payload' => [
                'content_ids' => [(string) $this->product->id],
                'content_name' => $this->product->name,
                'content_category' => $this->product->category?->name,
                'value' => round((float) $this->product->price * max(1, $this->quantity), 2),
                'currency' => 'BDT',
                'num_items' => max(1, $this->quantity),
                'items' => [[
                    'item_id' => (string) $this->product->id,
                    'item_name' => $this->product->name,
                    'price' => (float) $this->product->price,
                    'quantity' => max(1, $this->quantity),
                ]],
            ],
        ]);
        $this->redirect(route('cart'), navigate: true);
    }

    public ?string $wishlistPrompt = null;

    public function toggleWishlist(WishlistService $wishlist): void
    {
        $this->wishlistPrompt = null;

        if (! auth()->check()) {
            $this->wishlistPrompt = 'উইশলিস্টে সেভ করতে অনুগ্রহ করে লগইন করুন।';

            return;
        }

        $this->isWishlisted = $wishlist->toggle(auth()->id(), $this->product->id);
        $this->dispatch('wishlist-updated');
    }

    public function submitReview(): void
    {
        $this->reviewMessage = null;
        $this->reviewError = null;

        if (! auth()->check()) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        $this->validate([
            'reviewRating' => ['required', 'integer', 'min:1', 'max:5'],
            'reviewTitle' => ['nullable', 'string', 'max:120'],
            'reviewBody' => ['required', 'string', 'max:2000'],
        ]);

        $exists = ProductReview::query()
            ->where('product_id', $this->product->id)
            ->where('user_id', auth()->id())
            ->exists();

        if ($exists) {
            $this->reviewError = __('storefront.already_reviewed');

            return;
        }

        ProductReview::query()->create([
            'product_id' => $this->product->id,
            'user_id' => auth()->id(),
            'rating' => $this->reviewRating,
            'title' => $this->reviewTitle ?: null,
            'body' => $this->reviewBody,
            'status' => 'pending',
        ]);

        $this->reviewTitle = '';
        $this->reviewBody = '';
        $this->reviewRating = 5;
        $this->reviewMessage = __('storefront.review_thanks');
    }

    public function title(): string
    {
        return $this->product->meta_title
            ?: ($this->product->name.' - Sundoritoma');
    }

    public function render()
    {
        $this->product->load([
            'images' => fn ($q) => $q->where('is_admin_only', false)->orderBy('sort_order'),
        ]);

        // Prefer largest image for Messenger / WhatsApp link previews.
        $image = StorefrontAssets::largestAvailableUrl($this->product->primaryImagePath())
            ?? StorefrontAssets::url($this->product->primaryImagePath());

        $shareTitle = Seo::productShareTitle($this->product);

        $relatedProducts = collect();
        if ($this->product->category_id) {
            $relatedProducts = Product::query()
                ->with([
                    'category:id,name,slug',
                    'listingImage',
                ])
                ->published()
                ->where('category_id', $this->product->category_id)
                ->where('id', '!=', $this->product->id)
                ->orderBy('display_order')
                ->orderByDesc('id')
                ->limit(8)
                ->get();
        }

        $primaryPath = $this->product->primaryImagePath();
        $preloadImage = $primaryPath
            ? (StorefrontAssets::mediumUrl($primaryPath) ?? StorefrontAssets::url($primaryPath))
            : null;
        $preloadSrcset = $primaryPath
            ? StorefrontAssets::srcset($primaryPath, [
                'xs' => 480,
                'sm' => 800,
                'md' => 1200,
            ])
            : null;

        return view('livewire.storefront-product', [
            'relatedProducts' => $relatedProducts,
        ])
            ->title($this->title())
            ->layoutData([
                'seoOgTitle' => $shareTitle,
                'seoDescription' => Seo::description(
                    $this->product->meta_description
                        ?: ProductDescriptionHtml::forStorefront($this->product),
                    $this->product->name.' — high-quality handmade jewellery from Sundoritoma. Home delivery all over Bangladesh.',
                ),
                'seoCanonical' => route('product.show', $this->product),
                'seoImage' => $image,
                'seoImageAlt' => $this->product->name,
                'seoType' => 'product',
                'seoPriceAmount' => number_format((float) $this->product->price, 2, '.', ''),
                'seoPriceCurrency' => 'BDT',
                'seoAvailability' => $this->product->isInStock() ? 'instock' : 'oos',
                'seoJsonLd' => [
                    JsonLd::product($this->product),
                    JsonLd::productBreadcrumb($this->product),
                ],
                'seoPreloadImage' => $preloadImage,
                'seoPreloadImageSrcset' => $preloadSrcset,
            ]);
    }
}
