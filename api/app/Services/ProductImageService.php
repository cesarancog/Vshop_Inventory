<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Uploaded images are decoded and re-encoded, so only pixel data is ever
 * stored: embedded scripts, metadata and disguised files are discarded.
 */
class ProductImageService
{
    private const MAX_EDGE = 1000;

    private const MAX_PIXELS = 25_000_000;

    public function store(Product $product, string $sourcePath): string
    {
        $info = @getimagesize($sourcePath);

        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new BusinessRuleException('The file is not a valid JPEG, PNG or WebP image.', 'image');
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new BusinessRuleException('The image dimensions are too large (25 megapixels maximum).', 'image');
        }

        $source = @imagecreatefromstring((string) file_get_contents($sourcePath));

        if (! $source) {
            throw new BusinessRuleException('The image could not be read.', 'image');
        }

        $scale = min(1, self::MAX_EDGE / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));

        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);

        $webp = function_exists('imagewebp');
        ob_start();
        $webp ? imagewebp($target, null, 85) : imagepng($target);
        $bytes = ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        $path = 'products/'.Str::uuid().($webp ? '.webp' : '.png');
        Storage::disk('public')->put($path, $bytes);

        $this->delete($product);
        $product->forceFill(['image_path' => $path])->save();

        return $path;
    }

    public function delete(Product $product): void
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
            $product->forceFill(['image_path' => null])->save();
        }
    }
}
