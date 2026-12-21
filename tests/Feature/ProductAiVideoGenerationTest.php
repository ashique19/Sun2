<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminProducts;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductAiVideoGenerationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $cleanupDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanupDirs as $dir) {
            if (is_dir($dir)) {
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    private function adminUser(): User
    {
        $role = Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function makeProductWithImage(?Category $category = null, string $name = 'Test Necklace'): Product
    {
        $category ??= Category::query()->create([
            'name' => 'Necklaces',
            'slug' => 'necklaces-'.uniqid(),
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => 'product-'.uniqid(),
            'price' => 1200,
            'purchase_price' => 500,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        $imgDir = public_path('img/products/'.$product->id);
        File::ensureDirectoryExists($imgDir);
        $this->cleanupDirs[] = $imgDir;
        $this->cleanupDirs[] = public_path('video/products/'.$product->id);

        $imgPath = $imgDir.DIRECTORY_SEPARATOR.'primary.jpg';
        $img = imagecreatetruecolor(64, 64);
        imagejpeg($img, $imgPath, 85);
        imagedestroy($img);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => '/img/products/'.$product->id.'/primary.jpg',
            'alt' => $name,
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        return $product->fresh(['images', 'category']);
    }

    #[Test]
    public function generates_polls_saves_and_deletes_product_video_sequentially(): void
    {
        config([
            'gemini.api_key' => 'test-key',
            'gemini.video_model' => 'veo-3.0-fast-generate-001',
            'gemini.video_models' => ['veo-3.0-fast-generate-001'],
        ]);

        $category = Category::query()->create([
            'name' => 'Earrings',
            'slug' => 'earrings-'.uniqid(),
            'is_active' => true,
            'video_prompt' => 'Gentle earring sway with studio light shimmer.',
        ]);

        $product = $this->makeProductWithImage($category, 'Gold Jhumka');
        $fakeMp4 = "\x00\x00\x00\x18ftypmp42".str_repeat('V', 64);
        $pollCalls = 0;

        Http::fake(function (Request $request) use ($fakeMp4, &$pollCalls) {
            if (str_contains($request->url(), ':predictLongRunning')) {
                return Http::response([
                    'name' => 'models/veo-3.0-fast-generate-001/operations/op-123',
                ], 200);
            }

            if (str_contains($request->url(), 'operations/op-123')) {
                $pollCalls++;
                if ($pollCalls === 1) {
                    return Http::response(['name' => 'models/veo-3.0-fast-generate-001/operations/op-123', 'done' => false], 200);
                }

                return Http::response([
                    'name' => 'models/veo-3.0-fast-generate-001/operations/op-123',
                    'done' => true,
                    'response' => [
                        'generateVideoResponse' => [
                            'generatedSamples' => [[
                                'video' => ['uri' => 'https://generativelanguage.googleapis.com/v1beta/files/video-123:download?alt=media'],
                            ]],
                        ],
                    ],
                ], 200);
            }

            if (str_contains($request->url(), 'files/video-123:download')) {
                return Http::response($fakeMp4, 200, ['Content-Type' => 'video/mp4']);
            }

            return Http::response('Not found', 404);
        });

        $component = Livewire::actingAs($this->adminUser())
            ->test(AdminProducts::class)
            ->set('selected', [$product->id])
            ->call('openBulkVideoModal')
            ->assertSet('bulkVideoModalOpen', true)
            ->assertSet('bulkVideoPrompt', 'Gentle earring sway with studio light shimmer.')
            ->call('startBulkVideo')
            ->assertSet('bulkVideoRunning', true)
            ->assertSet('bulkVideoRows.0.status', 'polling')
            ->call('stepBulkVideo')
            ->assertSet('bulkVideoRunning', true)
            ->assertSet('bulkVideoRows.0.status', 'polling')
            ->call('stepBulkVideo')
            ->assertSet('bulkVideoRunning', false)
            ->assertSet('bulkVideoRows.0.status', 'success');

        $savedPath = $product->fresh()->video_path;
        $this->assertNotNull($savedPath);
        $this->assertStringStartsWith('/video/products/'.$product->id.'/', $savedPath);
        $this->assertFileExists(public_path(ltrim($savedPath, '/')));
        $this->assertSame($fakeMp4, file_get_contents(public_path(ltrim($savedPath, '/'))));

        $component->call('deleteGeneratedVideo', $product->id)
            ->assertSet('bulkVideoRows.0.video_path', null);

        $this->assertNull($product->fresh()->video_path);
        $this->assertFileDoesNotExist(public_path(ltrim($savedPath, '/')));
    }

    #[Test]
    public function stops_immediately_on_quota_error_without_processing_next_product(): void
    {
        config([
            'gemini.api_key' => 'test-key',
            'gemini.video_model' => 'veo-3.0-fast-generate-001',
            'gemini.video_models' => ['veo-3.0-fast-generate-001'],
        ]);

        $first = $this->makeProductWithImage(null, 'First Ring');
        $second = $this->makeProductWithImage(null, 'Second Ring');

        Http::fake([
            '*predictLongRunning*' => Http::response([
                'error' => ['message' => 'Quota exceeded for veo-3.0-fast-generate-001'],
            ], 429),
        ]);

        Livewire::actingAs($this->adminUser())
            ->test(AdminProducts::class)
            ->set('selected', [$first->id, $second->id])
            ->call('openBulkVideoModal')
            ->call('startBulkVideo')
            ->assertSet('bulkVideoRunning', false)
            ->assertSet('bulkVideoRows.0.status', 'failed')
            ->assertSet('bulkVideoRows.1.status', 'queued');

        $this->assertNull($first->fresh()->video_path);
        $this->assertNull($second->fresh()->video_path);
    }
}
