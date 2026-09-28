<?php

namespace Tests\Feature;

use App\Models\DataImport;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class BusinessTimestampTest extends FoundationTestCase
{
    public function test_validating_an_import_preserves_its_original_deadline(): void
    {
        $owner = $this->member();
        app(TenantContext::class)->set($owner->company_id);
        $deadline = now()->addDay()->startOfSecond();
        $batch = DataImport::create([
            'kind' => 'customers', 'filename' => 'deadline.csv',
            'created_by' => $owner->id, 'expires_at' => $deadline,
            'payload' => ['headers' => ['name'], 'rows' => [], 'skipped' => 0],
        ]);
        $batch->update(['status' => 'validated', 'mapping' => ['name' => 0]]);
        $this->assertTrue($batch->fresh()->expires_at->equalTo($deadline));
    }

    public function test_mysql_never_mutates_event_dates_or_deadlines_on_unrelated_updates(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Checks native MySQL/MariaDB timestamp metadata.');
        }
        $columns = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->whereRaw('LOWER(EXTRA) LIKE ?', ['%on update%'])->get();
        $this->assertCount(0, $columns, 'Business timestamps must not acquire implicit ON UPDATE behavior.');
    }
}
