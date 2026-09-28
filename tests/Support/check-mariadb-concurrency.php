<?php

use App\DataTransfer\ImportEngine;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DataImport;
use App\Models\InventoryMovement;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Storefront;
use App\Models\User;
use App\Services\InventoryLocationService;
use App\Services\InventoryQueryService;
use App\Services\OnlineOrderService;
use App\Services\SalesService;
use App\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Opt-in integration check. Run only against a migrated, disposable local database.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function verify(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

verify(app()->environment('testing') && DB::getDriverName() === 'mysql'
    && str_ends_with(DB::connection()->getDatabaseName(), '_concurrency')
    && in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true),
    'Requires APP_ENV=testing and a local disposable MySQL database ending in _concurrency.');
verify(function_exists('pcntl_fork'), 'Requires CLI PHP with pcntl.');
(new RolePermissionSeeder)->run();

/** Separate connections wait at a shared barrier before competing for the same rows. */
function race(array $jobs): array
{
    $dir = sys_get_temp_dir().'/retail-race-'.bin2hex(random_bytes(8));
    mkdir($dir, 0700);
    DB::disconnect();
    $children = [];
    try {
        foreach ($jobs as $i => $job) {
            $pid = pcntl_fork();
            verify($pid !== -1, 'Could not fork worker.');
            if ($pid === 0) {
                try {
                    DB::purge();
                    DB::connection()->getPdo();
                    touch($dir.'/ready-'.$i);
                    $deadline = microtime(true) + 15;
                    while (! is_file($dir.'/go')) {
                        verify(microtime(true) < $deadline, 'Barrier timed out.');
                        usleep(1000);
                    }
                    $result = ['status' => 'ok', 'id' => $job()];
                } catch (ValidationException $e) {
                    $result = ['status' => 'rejected', 'errors' => $e->errors()];
                } catch (Throwable $e) {
                    $result = ['status' => 'error', 'error' => $e->getMessage()];
                }
                file_put_contents($dir.'/result-'.$i, json_encode($result, JSON_THROW_ON_ERROR));
                DB::disconnect();
                exit(0);
            }
            $children[] = $pid;
        }
        $deadline = microtime(true) + 15;
        while (count(glob($dir.'/ready-*')) !== count($jobs)) {
            verify(microtime(true) < $deadline, 'Workers did not reach barrier.');
            usleep(1000);
        }
        touch($dir.'/go');
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            verify(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0, 'Worker failed.');
        }
        DB::purge();

        return array_map(fn ($i) => json_decode(file_get_contents($dir.'/result-'.$i), true, flags: JSON_THROW_ON_ERROR), array_keys($jobs));
    } finally {
        // Release any worker if setup failed; its barrier also has a timeout.
        touch($dir.'/go');
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }
        foreach (glob($dir.'/*') as $file) {
            unlink($file);
        }
        rmdir($dir);
    }
}

foreach (range(1, 3) as $round) {
    foreach (['pos-pos', 'pos-checkout', 'checkout-checkout', 'checkout-retry', 'import-retry'] as $scenario) {
        app(TenantContext::class)->clear();
        $company = Company::factory()->create();
        app(TenantContext::class)->set($company->id);
        $owner = User::factory()->create(['company_id' => $company->id, 'role_id' => Role::where('name', 'owner')->firstOrFail()->id]);
        Auth::login($owner);
        $location = app(InventoryLocationService::class)->save(['kind' => 'store', 'name' => 'Concurrency QA', 'status' => 'active']);
        $product = Product::create(['name' => 'Last unit', 'slug' => 'last-unit', 'sku_base' => 'QA', 'status' => 'active']);
        $variant = $product->variants()->create(['sku' => 'QA-M', 'size' => 'M', 'color' => 'Green', 'selling_price' => 100000, 'purchase_price' => 40000, 'status' => 'active']);
        $shop = Storefront::create(['slug' => 'qa-'.Str::uuid(), 'title' => 'QA', 'enabled' => true, 'inventory_location_id' => $location->id, 'pickup_enabled' => true, 'reservation_hours' => 24]);
        InventoryMovement::create(['inventory_location_id' => $location->id, 'product_variant_id' => $variant->id, 'type' => 'receipt', 'quantity' => 1, 'reserved_quantity' => 0, 'cost_total' => 40000, 'created_at' => now()]);
        $key = (string) Str::uuid();
        $sale = fn () => app(SalesService::class)->complete(['request_key' => (string) Str::uuid(), 'inventory_location_id' => $location->id, 'salesperson_id' => $owner->id, 'payment_method' => 'cash', 'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'expected_unit_price' => 100000]]])->id;
        $checkout = fn () => app(OnlineOrderService::class)->place($shop, [$variant->id => ['quantity' => 1, 'unit_price' => 100000]], ['request_key' => $scenario === 'checkout-retry' ? $key : (string) Str::uuid(), 'customer_name' => 'QA Buyer', 'phone' => '+77000000000', 'delivery_type' => 'pickup', 'payment_method' => 'cash'], hash('sha256', 'qa-session'))->id;
        if ($scenario === 'import-retry') {
            $batch = DataImport::create(['kind' => 'customers', 'filename' => 'qa.csv', 'created_by' => $owner->id, 'status' => 'validated', 'expires_at' => now()->addDay(), 'mapping' => ['external_id' => 0, 'name' => 1], 'payload' => ['headers' => ['external_id', 'name'], 'rows' => [['line' => 2, 'cells' => ['qa-buyer', 'QA Buyer']]], 'skipped' => 0]]);
            $import = fn () => app(ImportEngine::class)->confirm($batch)->id;
            $results = race([$import, $import]);
            verify(array_column($results, 'status') === ['ok', 'ok'] && $results[0]['id'] === $results[1]['id'], json_encode($results));
            verify(Customer::count() === 1 && $batch->fresh()->status === 'completed' && $batch->fresh()->payload === null, 'Import was applied more than once.');
        } else {
            $results = race(match ($scenario) {
                'pos-pos' => [$sale, $sale],
                'pos-checkout' => [$sale, $checkout],
                default => [$checkout, $checkout],
            });
            $statuses = array_column($results, 'status');
            sort($statuses);
            verify($statuses === ($scenario === 'checkout-retry' ? ['ok', 'ok'] : ['ok', 'rejected']), json_encode($results));
            verify(Sale::count() + OnlineOrder::count() === 1, 'More than one operation consumed the final unit.');
            $balance = app(InventoryQueryService::class)->balance($location->id, $variant->id);
            verify($balance['available'] === 0 && $balance['on_hand'] >= 0 && $balance['reserved'] >= 0, json_encode($balance));
            if ($scenario === 'checkout-retry') {
                verify($results[0]['id'] === $results[1]['id'] && $balance['reserved'] === 1, 'Retry duplicated a reservation.');
            }
        }
        echo "PASS round {$round}: {$scenario}\n";
    }
}
