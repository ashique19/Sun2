<?php

namespace App\Services\Admin\Vision;

use GdImage;
use RuntimeException;

class PerceptualHasher
{
    public const HASH_BITS = 64;

    public function __construct(
        private ?ImagePreprocessor $preprocessor = null,
    ) {
        $this->preprocessor ??= new ImagePreprocessor;
    }

    /**
     * 64-bit DCT perceptual hash (pHash).
     */
    public function dctHashBinary(string $binary): string
    {
        $image = @imagecreatefromstring($binary);

        if ($image === false) {
            throw new RuntimeException('Unsupported or corrupt image data.');
        }

        return $this->dctHashGdImage($image);
    }

    public function dctHashGdImage(GdImage $image): string
    {
        $image = $this->preprocessor->downscaleForHash($image);
        $size = 32;
        $resized = imagecreatetruecolor($size, $size);

        if ($resized === false) {
            imagedestroy($image);
            throw new RuntimeException('Could not allocate DCT hash buffer.');
        }

        imagecopyresampled(
            $resized,
            $image,
            0,
            0,
            0,
            0,
            $size,
            $size,
            imagesx($image),
            imagesy($image),
        );
        imagedestroy($image);

        $pixels = [];
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $pixels[$y][$x] = $this->grayAt($resized, $x, $y);
            }
        }
        imagedestroy($resized);

        $dct = $this->dctLowFrequencies($pixels, $size);
        $lowFreq = [];
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                if ($x === 0 && $y === 0) {
                    continue;
                }
                $lowFreq[] = $dct[$y][$x];
            }
        }

        $sorted = $lowFreq;
        sort($sorted);
        $median = $sorted[(int) floor(count($sorted) / 2)] ?? 0.0;

        $bits = '';
        foreach ($lowFreq as $value) {
            $bits .= $value > $median ? '1' : '0';
        }

        $bits = str_pad($bits, self::HASH_BITS, '0');

        return sprintf('%016s', base_convert($bits, 2, 16));
    }

    /**
     * Top-left 8×8 DCT coefficients.
     *
     * @param  array<int, array<int, float>>  $pixels
     * @return array<int, array<int, float>>
     */
    public function dctLowFrequencies(array $pixels, int $size): array
    {
        $low = 8;
        $cos = self::dctCosTable($size);
        $dct = [];

        for ($v = 0; $v < $low; $v++) {
            $cv = $v === 0 ? 1 / sqrt(2) : 1.0;
            for ($u = 0; $u < $low; $u++) {
                $sum = 0.0;
                for ($x = 0; $x < $size; $x++) {
                    $cosU = $cos[$u][$x];
                    for ($y = 0; $y < $size; $y++) {
                        $sum += $pixels[$y][$x] * $cosU * $cos[$v][$y];
                    }
                }
                $cu = $u === 0 ? 1 / sqrt(2) : 1.0;
                $dct[$v][$u] = 0.25 * $cu * $cv * $sum;
            }
        }

        return $dct;
    }

    /**
     * @return array<int, array<int, float>>
     */
    public static function dctCosTable(int $size): array
    {
        static $tables = [];

        if (isset($tables[$size])) {
            return $tables[$size];
        }

        $cos = [];
        for ($k = 0; $k < 8; $k++) {
            for ($n = 0; $n < $size; $n++) {
                $cos[$k][$n] = cos(((2 * $n + 1) * $k * M_PI) / (2 * $size));
            }
        }

        $tables[$size] = $cos;

        return $cos;
    }

    public function hammingDistance(string $hashA, string $hashB): int
    {
        $a = hex2bin(str_pad($hashA, 16, '0', STR_PAD_LEFT));
        $b = hex2bin(str_pad($hashB, 16, '0', STR_PAD_LEFT));

        if ($a === false || $b === false) {
            return self::HASH_BITS;
        }

        return $this->hammingPacked($a, $b);
    }

    public function hammingPacked(string $packedA, string $packedB): int
    {
        $popcount = self::popcountTable();
        $distance = 0;
        $length = min(strlen($packedA), strlen($packedB));

        for ($i = 0; $i < $length; $i++) {
            $distance += $popcount[ord($packedA[$i]) ^ ord($packedB[$i])];
        }

        return $distance;
    }

    /**
     * @return array<int, int>
     */
    public static function popcountTable(): array
    {
        static $table = null;

        if ($table !== null) {
            return $table;
        }

        $table = [];
        for ($i = 0; $i < 256; $i++) {
            $table[$i] = substr_count(decbin($i), '1');
        }

        return $table;
    }

    public function grayAt(GdImage $image, int $x, int $y): float
    {
        $rgb = imagecolorat($image, $x, $y);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;

        return 0.299 * $r + 0.587 * $g + 0.114 * $b;
    }
}
