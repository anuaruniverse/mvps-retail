<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CatalogService;
use App\Tenancy\TenantContext;

class CatalogTest extends FoundationTestCase
{
    private function productFor($user, string $sku = 'POLO'): Product
    {
        app(TenantContext::class)->set($user->company_id);
        try {
            return app(CatalogService::class)->saveProduct(['name' => 'Поло', 'sku_base' => $sku, 'status' => 'active']);
        } finally {
            app(TenantContext::class)->clear();
        }
    }

    private function variantData(): array
    {
        return ['sku' => 'POLO-L-BLACK', 'barcode' => '001234567890', 'size' => 'L', 'color' => 'Чёрный', 'purchase_price' => '8500,01', 'selling_price' => '19999.90', 'compare_price' => '25000', 'status' => 'active'];
    }

    public function test_product_and_variant_creation_editing_and_archive_preserve_history(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/catalog/categories', ['name' => 'Поло', 'status' => 'active'])->assertRedirect();
        $this->post('/catalog/brands', ['name' => 'Northline', 'status' => 'active'])->assertRedirect();
        $categoryId = Category::withoutGlobalScopes()->sole()->id;
        $brandId = Brand::withoutGlobalScopes()->sole()->id;
        $this->post('/products', ['name' => 'Essential Polo', 'sku_base' => 'POLO', 'category_id' => $categoryId, 'brand_id' => $brandId, 'status' => 'active', 'company_id' => 999])->assertRedirect();
        $product = Product::withoutGlobalScopes()->sole();
        $this->assertSame($owner->company_id, $product->company_id);
        $this->post('/products/'.$product->id.'/variants', $this->variantData())->assertRedirect();
        $variant = ProductVariant::withoutGlobalScopes()->sole();
        $this->assertSame(850001, $variant->purchase_price);
        $this->assertSame(1999990, $variant->selling_price);
        $this->assertSame('001234567890', $variant->barcode);
        $this->get('/products')->assertOk()->assertSee('Essential Polo');
        $this->get('/products/'.$product->id)->assertOk()->assertSee('19 999,90');
        $this->get('/products/create')->assertOk();
        $this->get('/products/'.$product->id.'/edit')->assertOk();
        $this->get('/products/'.$product->id.'/variants/create')->assertOk();
        $this->get('/products/'.$product->id.'/variants/'.$variant->id.'/edit')->assertOk();
        $this->patch('/products/'.$product->id.'/variants/'.$variant->id, array_replace($this->variantData(), ['selling_price' => '20000.01']))->assertRedirect();
        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'selling_price' => 2000001]);
        $this->put('/products/'.$product->id, ['name' => 'Updated Polo', 'sku_base' => 'POLO', 'status' => 'active'])->assertRedirect();
        $this->delete('/products/'.$product->id)->assertRedirect();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'status' => 'archived', 'deleted_at' => null]);
        $this->assertDatabaseCount('product_variants', 1);
    }

    public function test_prices_duplicate_sku_barcode_and_size_color_are_validated(): void
    {
        $user = $this->member();
        $product = $this->productFor($user);
        $this->actingAs($user);
        $url = '/products/'.$product->id.'/variants';
        $this->post($url, $this->variantData())->assertRedirect();
        $this->post($url, $this->variantData())->assertSessionHasErrors(['sku', 'barcode', 'size']);
        foreach (['1.001', '-1', '1e3'] as $invalid) {
            $this->post($url, array_replace($this->variantData(), ['sku' => 'OTHER', 'barcode' => null, 'size' => 'XL', 'selling_price' => $invalid]))->assertSessionHasErrors('selling_price');
        }
        $this->post($url, array_replace($this->variantData(), ['sku' => 'OTHER', 'barcode' => null, 'size' => 'XL', 'compare_price' => '1']))->assertSessionHasErrors('compare_price');
        $this->assertDatabaseCount('product_variants', 1);
    }

    public function test_barcode_lookup_is_exact_and_preserves_leading_zeroes(): void
    {
        $user = $this->member();
        $p = $this->productFor($user);
        $this->actingAs($user)->post('/products/'.$p->id.'/variants', $this->variantData());
        $this->get('/catalog/barcode?barcode=001234567890')->assertRedirect('/products/'.$p->id);
        $this->get('/catalog/barcode?barcode=1234567890')->assertOk()->assertSee('Штрихкод не найден');
        $this->get('/products?q=001234567890')->assertOk()->assertSee('Поло');
        $this->delete('/products/'.$p->id);
        $this->get('/catalog/barcode?barcode=001234567890')->assertOk()->assertSee('Штрихкод не найден');
    }

    public function test_tenant_relationships_and_nested_variant_binding_cannot_be_forged(): void
    {
        $a = $this->member();
        $b = $this->member();
        $pa = $this->productFor($a);
        $pb = $this->productFor($b);
        $other = $this->productFor($a, 'SECOND');
        app(TenantContext::class)->set($b->company_id);
        $foreignCategory = Category::create(['name' => 'Private']);
        $foreignBrand = Brand::create(['name' => 'Private']);
        app(TenantContext::class)->clear();
        $this->actingAs($a)->get('/products/'.$pb->id)->assertNotFound();
        $this->get('/products/'.$pb->id.'/edit')->assertNotFound();
        $this->delete('/products/'.$pb->id)->assertNotFound();
        $this->post('/products', ['name' => 'Forged', 'sku_base' => 'FORGED', 'status' => 'active', 'category_id' => $foreignCategory->id, 'brand_id' => $foreignBrand->id])->assertSessionHasErrors(['category_id', 'brand_id']);
        $this->get('/catalog/categories/'.$foreignCategory->id.'/edit')->assertNotFound();
        $this->post('/products/'.$pa->id.'/variants', $this->variantData());
        $variant = ProductVariant::withoutGlobalScopes()->sole();
        $this->patch('/products/'.$other->id.'/variants/'.$variant->id, $this->variantData())->assertNotFound();
        $this->actingAs($b)->get('/catalog/barcode?barcode=001234567890')->assertOk()->assertSee('Штрихкод не найден');
        $this->post('/products/'.$pb->id.'/variants', $this->variantData())->assertRedirect();
        $this->assertDatabaseCount('product_variants', 2);
    }

    public function test_permission_and_demo_write_protection(): void
    {
        $user = $this->member('salesperson');
        $this->actingAs($user)->get('/products')->assertForbidden();
        $this->post('/products', [])->assertForbidden();
        $company = Company::factory()->create(['is_demo' => true]);
        $owner = $this->member('owner', $company);
        $this->actingAs($owner)->get('/products')->assertOk();
        $this->post('/products', ['name' => 'Attempt', 'sku_base' => 'ATTEMPT', 'status' => 'active'])->assertForbidden();
    }

    public function test_default_categories_are_idempotent_and_taxonomy_edit_works(): void
    {
        $this->actingAs($this->member())->post('/catalog/categories/defaults')->assertRedirect();
        $this->post('/catalog/categories/defaults')->assertRedirect();
        $this->assertDatabaseCount('categories', 10);
        $id = Category::withoutGlobalScopes()->first()->id;
        $this->get('/catalog/categories/'.$id.'/edit')->assertOk();
        $this->patch('/catalog/categories/'.$id, ['name' => 'Новое имя', 'description' => 'Описание', 'status' => 'archived'])->assertRedirect();
        $this->assertDatabaseHas('categories', ['id' => $id, 'name' => 'Новое имя', 'status' => 'archived']);
    }
}
