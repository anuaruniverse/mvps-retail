<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProductImageService
{
    public function upload(Product $product, UploadedFile $file): ProductImage
    {
        $disk = (string) config('catalog.image_disk');
        $path = 'companies/'.$product->company_id.'/products/'.$product->id.'/'.Str::uuid();
        $source = @imagecreatefromstring($file->get());
        if (! $source) {
            throw ValidationException::withMessages(['image' => 'Не удалось прочитать изображение.']);
        }
        $paths = [$path.'.webp', $path.'-thumb.webp'];
        try {
            foreach ([1000, 320] as $i => $limit) {
                $scale = min(1, $limit / max(imagesx($source), imagesy($source)));
                $resized = imagescale($source, max(1, (int) (imagesx($source) * $scale)), max(1, (int) (imagesy($source) * $scale)));
                if (! $resized) {
                    throw new RuntimeException('Image resize failed.');
                }
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $stream = fopen('php://temp', 'w+b');
                try {
                    if (! imagewebp($resized, $stream, 80)) {
                        throw new RuntimeException('WebP encoding failed.');
                    }
                    rewind($stream);
                    if (! Storage::disk($disk)->put($paths[$i], $stream)) {
                        throw new RuntimeException('Image storage failed.');
                    }
                } finally {
                    fclose($stream);
                    imagedestroy($resized);
                }
            }

            return DB::transaction(function () use ($product, $disk, $paths): ProductImage {
                $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
                if ($locked->images()->count() >= config('catalog.max_images')) {
                    throw ValidationException::withMessages(['image' => 'Максимум 8 изображений на товар.']);
                }

                return $locked->images()->create(['disk' => $disk, 'path' => $paths[0], 'thumbnail_path' => $paths[1]]);
            });
        } catch (Throwable $error) {
            Storage::disk($disk)->delete($paths);
            throw $error;
        } finally {
            imagedestroy($source);
        }
    }
}
