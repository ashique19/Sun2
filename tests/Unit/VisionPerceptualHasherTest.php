<?php

namespace Tests\Unit;

use App\Services\Admin\Vision\ImagePreprocessor;
use App\Services\Admin\Vision\PerceptualHasher;
use PHPUnit\Framework\TestCase;

class VisionPerceptualHasherTest extends TestCase
{
    public function test_hamming_distance_exact_match(): void
    {
        $hasher = new PerceptualHasher;
        $hash = 'ef9a613621a59800';

        $this->assertSame(0, $hasher->hammingDistance($hash, $hash));
    }

    public function test_hamming_distance_differs(): void
    {
        $hasher = new PerceptualHasher;
        // 0x00 and 0x01 differ by 1 bit
        $hashA = '0000000000000000';
        $hashB = '0000000000000001';

        $this->assertSame(1, $hasher->hammingDistance($hashA, $hashB));
    }

    public function test_dct_hash_generates_16_char_hex(): void
    {
        $hasher = new PerceptualHasher;
        $image = imagecreatetruecolor(32, 32);
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        $hash = $hasher->dctHashBinary($bytes);

        $this->assertSame(16, strlen($hash));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $hash);
    }

    public function test_image_preprocessor_center_crop(): void
    {
        $preprocessor = new ImagePreprocessor;
        $image = imagecreatetruecolor(100, 100);

        $cropped = $preprocessor->centerCropCopy($image, 0.5);

        $this->assertSame(50, imagesx($cropped));
        $this->assertSame(50, imagesy($cropped));

        imagedestroy($image);
        imagedestroy($cropped);
    }
}
