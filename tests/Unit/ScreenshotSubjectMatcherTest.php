<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Services\Admin\GeminiClient;
use App\Services\Admin\ScreenshotSubjectDetector;
use App\Services\Channels\ChannelMessageImageMatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ScreenshotSubjectMatcherTest extends TestCase
{
    use RefreshDatabase;

    private function tinyPngBytes(): string
    {
        $im = imagecreatetruecolor(400, 800);
        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    #[Test]
    public function detector_extracts_crop_and_website_slug_and_sku_in_single_call(): void
    {
        config()->set('channels.ai_draft.image_subject_detect', true);

        $gemini = Mockery::mock(GeminiClient::class);
        $gemini->shouldReceive('isConfigured')->andReturn(true);
        $gemini->shouldReceive('generateJsonFromParts')->once()->andReturn([
            'left' => 0.05,
            'top' => 0.18,
            'width' => 0.90,
            'height' => 0.45,
            'confidence' => 0.93,
            'visible_url_slug' => 'https://sundoritoma.com/product/pahari-alchora-set',
            'visible_sku' => 'SUN-1042',
            'visible_title' => 'Pahari Alchora Set',
        ]);

        $detector = new ScreenshotSubjectDetector($gemini);
        $subject = $detector->detectSubject($this->tinyPngBytes(), 'image/png');

        $this->assertNotNull($subject);
        $this->assertSame('pahari-alchora-set', $subject['visible_url_slug']);
        $this->assertSame('SUN-1042', $subject['visible_sku']);
        $this->assertSame('Pahari Alchora Set', $subject['visible_title']);
        $this->assertNotNull($subject['crop']);
        $this->assertSame(0.05, $subject['crop']['left']);
    }

    #[Test]
    public function search_binary_matches_published_product_from_website_screenshot_slug(): void
    {
        $product = Product::query()->create([
            'name' => 'Pahari Alchora Set',
            'slug' => 'pahari-alchora-set',
            'sku' => 'SUN-1042',
            'price' => 850,
            'purchase_price' => 400,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        $detector = Mockery::mock(ScreenshotSubjectDetector::class);
        $detector->shouldReceive('isEnabled')->once()->andReturn(true);
        $detector->shouldReceive('detectSubject')->once()->andReturn([
            'crop' => null,
            'visible_sku' => null,
            'visible_url_slug' => 'pahari-alchora-set',
            'visible_title' => 'Pahari Alchora Set',
        ]);
        $this->app->instance(ScreenshotSubjectDetector::class, $detector);

        $result = app(ChannelMessageImageMatchService::class)->searchBinary($this->tinyPngBytes());

        $this->assertTrue($result['confident']);
        $this->assertCount(1, $result['rows']);
        $this->assertSame($product->id, $result['rows'][0]['product_id']);
    }
}
