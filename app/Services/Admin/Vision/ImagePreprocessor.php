<?php

namespace App\Services\Admin\Vision;

use GdImage;
use RuntimeException;

class ImagePreprocessor
{
    public const HASH_MAX_EDGE = 512;

    public function downscaleForHash(GdImage $image, int $maxEdge = self::HASH_MAX_EDGE): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $currentMax = max($width, $height);

        if ($currentMax <= $maxEdge) {
            return $image;
        }

        $scale = $maxEdge / $currentMax;
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $scaled = imagescale($image, $newWidth, $newHeight);
        imagedestroy($image);

        if ($scaled === false) {
            throw new RuntimeException('Could not downscale image for hashing.');
        }

        return $scaled;
    }

    public function centerCropCopy(GdImage $image, float $fraction): GdImage
    {
        $fraction = max(0.1, min(0.95, $fraction));
        $width = imagesx($image);
        $height = imagesy($image);
        $cropWidth = max(1, (int) round($width * $fraction));
        $cropHeight = max(1, (int) round($height * $fraction));
        $x = (int) max(0, ($width - $cropWidth) / 2);
        $y = (int) max(0, ($height - $cropHeight) / 2);

        $cropped = imagecreatetruecolor($cropWidth, $cropHeight);

        if ($cropped === false) {
            throw new RuntimeException('Could not allocate center crop buffer.');
        }

        imagecopy($cropped, $image, 0, 0, $x, $y, $cropWidth, $cropHeight);

        return $cropped;
    }

    public function centerCrop(GdImage $image, float $fraction): GdImage
    {
        $cropped = $this->centerCropCopy($image, $fraction);
        imagedestroy($image);

        return $cropped;
    }
}
