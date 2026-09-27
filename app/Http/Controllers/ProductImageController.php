<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadProductImageRequest;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ProductImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImageController extends Controller
{
    public function store(UploadProductImageRequest $request, Product $product, ProductImageService $service): RedirectResponse
    {
        $service->upload($product, $request->file('image'));

        return back()->with('status', 'Изображение добавлено.');
    }

    public function show(Request $request, Product $product, ProductImage $image): StreamedResponse
    {
        Gate::authorize('view', $image);
        $path = $request->boolean('thumbnail') ? $image->thumbnail_path : $image->path;
        abort_unless(Storage::disk($image->disk)->exists($path), 404);

        return Storage::disk($image->disk)->response($path, null, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }
}
