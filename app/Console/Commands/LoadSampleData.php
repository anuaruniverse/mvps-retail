<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditService;
use App\Services\InventoryLocationService;
use App\Services\InventoryService;
use App\Services\SalesService;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class LoadSampleData extends Command
{
    protected $signature = 'retail:sample-data {company : ID локальной компании}';

    protected $description = 'Добавить вымышленные товары, остатки и продажи для локального просмотра аналитики';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Тестовые данные доступны только в local/testing.');

            return self::FAILURE;
        }
        $company = Company::withoutGlobalScopes()->find($this->argument('company'));
        $owner = $company ? User::where('company_id', $company->id)->whereHas('role', fn ($q) => $q->where('name', 'owner'))->first() : null;
        if (! $owner || $company->is_demo) {
            $this->error('Нужна обычная локальная компания с владельцем.');

            return self::FAILURE;
        }
        $context = app(TenantContext::class);
        $previousTenant = $context->id();
        $previousUser = Auth::user();
        $previousNow = Carbon::getTestNow();
        $previousImmutableNow = CarbonImmutable::getTestNow();
        $now = CarbonImmutable::now('UTC');
        try {
            $context->set($company->id);
            Auth::setUser($owner);
            $loaded = DB::transaction(function () use ($company, $owner, $now) {
                $company = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
                if (AuditLog::where('action', 'sample_data_loaded')->exists()) {
                    return false;
                }
                // Reserved prefix keeps this dataset separate from existing real catalogue records.
                if (Product::withTrashed()->where('sku_base', 'like', 'SAMPLE-%')->exists()) {
                    throw new RuntimeException('Префикс SAMPLE уже занят; данные не изменены.');
                }
                $at = function (CarbonImmutable $time): void {
                    Carbon::setTestNow($time);
                    CarbonImmutable::setTestNow($time);
                };
                $at($now->subDays(140));
                $locations = app(InventoryLocationService::class);
                $warehouse = $locations->save(['kind' => 'warehouse', 'name' => '[ТЕСТ] Центральный склад', 'status' => 'active']);
                $shops = collect([
                    $locations->save(['kind' => 'store', 'name' => '[ТЕСТ] MEGA Алматы', 'status' => 'active']),
                    $locations->save(['kind' => 'store', 'name' => '[ТЕСТ] Dostyk Plaza', 'status' => 'active']),
                ]);
                $categories = [];
                foreach (['Верхняя одежда', 'Базовая одежда', 'Брюки'] as $name) {
                    $categories[] = Category::create(['name' => '[ТЕСТ] '.$name, 'status' => 'active']);
                }
                $variants = collect();
                $names = ['Футболка Essential', 'Поло City', 'Худи Weekend', 'Джинсы Straight', 'Куртка Urban', 'Кардиган Soft'];
                foreach ($names as $i => $name) {
                    $product = Product::create(['name' => $name.' [ТЕСТ]', 'slug' => 'sample-product-'.$i, 'sku_base' => 'SAMPLE-'.$i, 'category_id' => $categories[$i % 3]->id, 'description' => 'Вымышленный товар для проверки интерфейса.', 'status' => 'active']);
                    foreach (['S', 'M', 'L'] as $size) {
                        foreach (['Чёрный', 'Бежевый'] as $c => $color) {
                            $variants->push($product->variants()->create(['sku' => 'SAMPLE-'.$i.'-'.$size.'-'.$c, 'size' => $size, 'color' => $color, 'purchase_price' => 450000 + $i * 200000, 'selling_price' => 990000 + $i * 400000, 'reorder_point' => 5, 'safety_stock' => 2, 'lead_time_days' => 7, 'status' => 'active']));
                        }
                    }
                }
                $inventory = app(InventoryService::class);
                $receive = function ($location, $rows) use ($inventory) {
                    $doc = $inventory->draft(['type' => 'receipt', 'source_location_id' => $location->id, 'document_date' => now()->toDateString(), 'supplier' => '[ТЕСТ] Учебный поставщик', 'note' => 'Вымышленные данные для проверки интерфейса.', 'items' => $rows]);
                    $inventory->post($doc);
                };
                $receive($warehouse, $variants->map(fn ($v) => ['product_variant_id' => $v->id, 'quantity' => 60, 'purchase_price' => Money::input($v->purchase_price)])->all());
                foreach ($shops as $s => $shop) {
                    $receive($shop, $variants->map(fn ($v, $index) => ['product_variant_id' => $v->id, 'quantity' => $index === 35 ? ($s === 0 ? 1 : 0) : 35, 'purchase_price' => Money::input($v->purchase_price)])->filter(fn ($r) => $r['quantity'] > 0)->values()->all());
                }
                $customers = collect();
                for ($i = 1; $i <= 16; $i++) {
                    $customers->push(Customer::create(['name' => 'Покупатель '.$i.' [ТЕСТ]', 'email' => 'sample-'.$company->id.'-'.$i.'@example.test', 'status' => 'active']));
                }
                $sales = app(SalesService::class);
                $returns = [];
                // Create every historical event in order through the same stock/cost services as POS.
                for ($days = 59; $days >= 0; $days--) {
                    // Today stays before the actual current instant, even just after midnight.
                    $at($days === 0 ? $now->subMinute() : $now->timezone($company->timezone)->subDays($days)->setTime(9 + ($days % 7), 15)->utc());
                    for ($j = 0; $j < 4; $j++) {
                        $v = $variants[$j < 2 ? ($days + $j) % 6 : (6 + ($days * 2 + $j) % 24)];
                        $sale = $sales->complete(['request_key' => (string) Str::uuid(), 'inventory_location_id' => $shops[$j % 2]->id, 'salesperson_id' => $owner->id, 'customer_id' => $customers[($days + $j) % 16]->id, 'discount' => $j === 0 ? '500.00' : '0', 'payment_method' => ['kaspi', 'card', 'cash'][$j % 3], 'marketing_source' => ['Instagram [ТЕСТ]', 'Витрина [ТЕСТ]', 'Рекомендация [ТЕСТ]'][$j % 3], 'campaign_label' => 'Учебные продажи', 'items' => [['product_variant_id' => $v->id, 'quantity' => 1 + ($days + $j) % 2, 'expected_unit_price' => $v->selling_price]]]);
                        if ($days % 8 === 0 && $j === 0) {
                            $returns[] = $sale;
                        }
                    }
                }
                $at($now->subSeconds(20));
                foreach ($returns as $sale) {
                    $sales->returnItems($sale, ['request_key' => (string) Str::uuid(), 'reason' => 'wrong_size', 'note' => '[ТЕСТ] Частичный возврат', 'items' => [['sale_item_id' => $sale->items()->firstOrFail()->id, 'quantity' => 1]]]);
                }
                $at($now);
                app(AuditService::class)->record('sample_data_loaded', $company, [], ['products' => 6, 'variants' => 36, 'sales' => 240, 'returns' => count($returns), 'customers' => 16, 'fictional' => true]);

                return true;
            }, 3);
            $this->info($loaded ? 'Тестовые данные добавлены в «'.$company->name.'»: 6 товаров, 36 SKU, 2 магазина, склад, 16 покупателей, 240 продаж и 8 возвратов.' : 'Тестовые данные уже загружены. Повторных записей нет.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Загрузка отменена целиком: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            Carbon::setTestNow($previousNow);
            CarbonImmutable::setTestNow($previousImmutableNow);
            $previousTenant === null ? $context->clear() : $context->set($previousTenant);
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
        }
    }
}
