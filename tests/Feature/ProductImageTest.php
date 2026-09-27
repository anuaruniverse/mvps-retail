<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ProductImageTest extends FoundationTestCase
{
    private function product($user): Product
    {
        app(TenantContext::class)->set($user->company_id);
        try {
            return Product::create(['name' => 'Фото товара', 'slug' => 'photo', 'sku_base' => 'PHOTO', 'status' => 'active']);
        } finally {
            app(TenantContext::class)->clear();
        }
    }

    public function test_images_are_optimized_as_webp_with_private_thumbnails(): void
    {
        Storage::fake('local');
        $user = $this->member();
        $product = $this->product($user);
        $this->actingAs($user)->post('/products/'.$product->id.'/images', ['image' => UploadedFile::fake()->image('photo.jpg', 1600, 1200)])->assertRedirect();
        $image = ProductImage::withoutGlobalScopes()->sole();
        Storage::disk('local')->assertExists([$image->path, $image->thumbnail_path]);
        $full = getimagesizefromstring(Storage::disk('local')->get($image->path));
        $thumb = getimagesizefromstring(Storage::disk('local')->get($image->thumbnail_path));
        $this->assertSame('image/webp', $full['mime']);
        $this->assertSame(1000, $full[0]);
        $this->assertSame(320, $thumb[0]);
        $this->get('/products/'.$product->id.'/images/'.$image->id)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/products')->assertOk();
        $this->get('/products/'.$product->id)->assertOk();
        $this->actingAs($this->member())->get('/products/'.$product->id.'/images/'.$image->id)->assertNotFound();
    }

    public function test_bad_mime_large_dimensions_and_file_size_are_rejected(): void
    {
        Storage::fake('local');
        $user = $this->member();
        $product = $this->product($user);
        $this->actingAs($user);
        $url = '/products/'.$product->id.'/images';
        $this->post($url, ['image' => UploadedFile::fake()->create('script.php', 1, 'text/plain')])->assertSessionHasErrors('image');
        $this->post($url, ['image' => UploadedFile::fake()->image('huge.jpg', 2401, 1)])->assertSessionHasErrors('image');
        $this->post($url, ['image' => UploadedFile::fake()->image('huge.jpg')->size(4097)])->assertSessionHasErrors('image');
        $this->assertDatabaseCount('product_images', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_failed_storage_write_does_not_create_image_record(): void
    {
        $user = $this->member();
        $product = $this->product($user);
        Storage::shouldReceive('disk')->andReturnSelf();
        Storage::shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('delete')->once()->andReturn(true);
        $this->withoutExceptionHandling();
        $this->expectException(\RuntimeException::class);
        $this->actingAs($user)->post('/products/'.$product->id.'/images', ['image' => UploadedFile::fake()->image('photo.jpg')]);
    }

    public function test_image_limit_cleans_up_unattached_files(): void
    {
        Storage::fake('local');
        config(['catalog.max_images' => 1]);
        $user = $this->member();
        $p = $this->product($user);
        $this->actingAs($user);
        $url = '/products/'.$p->id.'/images';
        $this->post($url, ['image' => UploadedFile::fake()->image('first.jpg')])->assertRedirect();
        $this->post($url, ['image' => UploadedFile::fake()->image('second.jpg')])->assertSessionHasErrors('image');
        $this->assertDatabaseCount('product_images', 1);
        $this->assertCount(2,Storage::disk('local')->allFiles());
    }
}
