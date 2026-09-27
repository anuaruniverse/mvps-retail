<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use LogicException;

class TenantModelTest extends FoundationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('tenant_test_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('name');
            $table->timestamps();
        });
    }

    public function test_company_scope_filters_records_and_defaults_to_no_access(): void
    {
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $context = app(TenantContext::class);
        $context->set($a->id);
        $recordA = TenantTestRecord::create(['name' => 'Company A']);
        $context->set($b->id);
        TenantTestRecord::create(['name' => 'Company B']);
        $this->assertSame(['Company B'], TenantTestRecord::pluck('name')->all());
        $this->assertNull(TenantTestRecord::find($recordA->id));
        $context->clear();
        $this->assertSame(0, TenantTestRecord::count());
    }

    public function test_create_rejects_a_foreign_company_id(): void
    {
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        app(TenantContext::class)->set($a->id);
        $this->expectException(LogicException::class);
        TenantTestRecord::create(['name' => 'Invalid', 'company_id' => $b->id]);
    }

    public function test_records_cannot_be_reassigned_to_another_company(): void
    {
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        app(TenantContext::class)->set($a->id);
        $record = TenantTestRecord::create(['name' => 'Original']);
        $this->expectException(LogicException::class);
        $record->update(['company_id' => $b->id]);
    }

    public function test_create_requires_an_explicit_tenant(): void
    {
        $this->expectException(LogicException::class);
        TenantTestRecord::create(['name' => 'Unowned']);
    }
}
class TenantTestRecord extends Model
{
    use BelongsToCompany;

    protected $table = 'tenant_test_records';

    protected $guarded = [];
}
