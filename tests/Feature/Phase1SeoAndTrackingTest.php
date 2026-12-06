<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class Phase1SeoAndTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(array $overrides = []): Product
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'necklaces'],
            ['name' => 'Necklaces', 'is_active' => true],
        );

        $product = Product::query()->create(array_merge([
            'category_id' => $category->id,
            'name' => 'Oxidized Choker Set',
            'slug' => 'oxidized-choker-set-'.uniqid(),
            'sku' => 'OCS-'.uniqid(),
            'price' => 1250,
            'purchase_price' => 500,
            'stock_quantity' => 5,
            'is_published' => true,
            'display_order' => 0,
        ], $overrides));

        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'products/test-choker.jpg',
            'is_primary' => true,
            'is_admin_only' => false,
            'sort_order' => 0,
        ]);

        return $product;
    }

    #[Test]
    public function product_page_has_no_third_party_ads_and_emits_view_content_and_rich_json_ld(): void
    {
        $product = $this->createProduct();

        $response = $this->get(route('product.show', $product));

        $response->assertOk()
            ->assertSee('ViewContent', false)
            ->assertSee('https://www.facebook.com/sundoritoma.com.bd', false)
            ->assertSee('OfferShippingDetails', false)
            ->assertSee('MerchantReturnPolicy', false)
            ->assertDontSee('exit-interstitial', false)
            ->assertDontSee('adsterra', false);

        $this->get('/ads-lab')->assertNotFound();
    }

    #[Test]
    public function google_merchant_and_meta_catalog_feeds_output_in_stock_products_only(): void
    {
        $inStock = $this->createProduct(['name' => 'In Stock Jhumka', 'stock_quantity' => 8, 'price' => 650]);
        $outOfStock = $this->createProduct(['name' => 'Sold Out Bangle', 'stock_quantity' => 0, 'price' => 900]);

        foreach (['feeds.google-merchant', 'feeds.meta-catalog'] as $routeName) {
            $response = $this->get(route($routeName));

            $response->assertOk()
                ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
                ->assertSee('In Stock Jhumka', false)
                ->assertSee('<g:id>'.$inStock->id.'</g:id>', false)
                ->assertSee('<g:price>650.00 BDT</g:price>', false)
                ->assertDontSee('Sold Out Bangle', false)
                ->assertDontSee('<g:id>'.$outOfStock->id.'</g:id>', false);
        }
    }

    #[Test]
    public function meta_capi_fires_server_side_purchase_on_order_creation_and_deduplicates(): void
    {
        config()->set('services.meta.pixel_id', '952667959398529');
        config()->set('services.meta.capi_access_token', 'test-capi-token');

        $captured = [];
        Http::fake([
            'https://graph.facebook.com/*' => function ($request) use (&$captured) {
                $captured[] = $request->data();

                return Http::response(['events_received' => 1], 200);
            },
        ]);

        $order = Order::query()->create([
            'order_number' => 'ORD-CAPI-1001',
            'name' => 'Nusrat Jahan',
            'phone' => '01712345678',
            'address' => 'Dhanmondi 8A',
            'city' => 'Dhaka',
            'payment_method' => 'cod',
            'status' => Order::STATUS_NEW,
            'placed_via' => Order::PLACED_VIA_MESSENGER,
            'subtotal' => 1500,
            'delivery_charge' => 70,
            'total' => 1570,
            'placed_at' => now(),
        ]);

        $this->assertCount(1, $captured);
        $event = $captured[0]['data'][0];
        $this->assertSame('Purchase', $event['event_name']);
        $this->assertSame('order-'.$order->id, $event['event_id']);
        $this->assertSame('chat', $event['action_source']);
        $this->assertSame(1570.0, (float) $event['custom_data']['value']);
        $this->assertSame('BDT', $event['custom_data']['currency']);
        $this->assertSame([hash('sha256', '8801712345678')], $event['user_data']['ph']);
    }
}
