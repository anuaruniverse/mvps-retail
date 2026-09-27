<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CatalogIntegrityTest extends FoundationTestCase
{
    public function test_database_rejects_cross_company_brand_even_if_validation_is_bypassed(): void
    {
        $a = $this->member();
        $b = $this->member();
        app(TenantContext::class)->set($b->company_id);
        $brand = Brand::create(['name' => 'Private']);
        app(TenantContext::class)->clear();
        $this->expectException(QueryException::class);
        DB::table('products')->insert(['company_id' => $a->company_id, 'brand_id' => $brand->id, 'name' => 'Bad', 'slug' => 'bad', 'sku_base' => 'BAD', 'status' => 'active']);
    }

    public function test_price_audit_has_actor_tenant_and_exact_before_after_values(): void
    {
        $user = $this->member();
        $this->actingAs($user)->post('/products', ['name' => 'Polo', 'sku_base' => 'P', 'status' => 'active']);
        $p = Product::withoutGlobalScopes()->sole();
        $data = ['sku' => 'P-L', 'size' => 'L', 'color' => 'Black', 'purchase_price' => '10.01', 'selling_price' => '20.02', 'status' => 'active'];
        $this->post('/products/'.$p->id.'/variants', $data);
        $v = ProductVariant::withoutGlobalScopes()->sole();
        $this->patch('/products/'.$p->id.'/variants/'.$v->id, array_replace($data, ['selling_price' => '21.03']))->assertRedirect();
        $audit = DB::table('audit_logs')->where('action', 'price_change')->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame($user->company_id, $audit->company_id);
        $this->assertSame(2002, json_decode($audit->before, true)['selling_price']);
        $this->assertSame(2103, json_decode($audit->after, true)['selling_price']);
        $this->delete('/products/'.$p->id)->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'product_status_change', 'model_id' => $p->id]);
    }

    public function test_price_update_rolls_back_if_audit_cannot_be_written(): void
    {
        $user = $this->member();
        $this->actingAs($user)->post('/products', ['name' => 'Polo', 'sku_base' => 'P', 'status' => 'active']);
        $p = Product::withoutGlobalScopes()->sole();
        $data = ['sku' => 'P-L', 'size' => 'L', 'color' => 'Black', 'purchase_price' => '10', 'selling_price' => '20', 'status' => 'active'];
        $this->post('/products/'.$p->id.'/variants', $data);
        $v = ProductVariant::withoutGlobalScopes()->sole();
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('Simulated audit failure'));
        $this->patch('/products/'.$p->id.'/variants/'.$v->id, array_replace($data, ['selling_price' => '21']))->assertStatus(500);
        $this->assertDatabaseHas('product_variants', ['id' => $v->id, 'selling_price' => 2000]);
    }
}
