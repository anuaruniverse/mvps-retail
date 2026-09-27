<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\InventoryLocation;
use App\Models\Storefront;
use App\Models\User;
use App\Services\AuditService;
use App\Services\InventoryQueryService;
use App\Services\OnlineOrderService;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LoadSampleStorefront extends Command
{
    protected $signature = 'retail:sample-storefront {company}';

    protected $description = 'Создать локальную тестовую витрину и четыре вымышленных заказа';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Только local/testing.');

            return self::FAILURE;
        }
        $company = Company::withoutGlobalScopes()->find($this->argument('company'));
        $owner = $company ? User::where('company_id', $company->id)->whereHas('role', fn ($q) => $q->where('name', 'owner'))->first() : null;
        if (! $owner || $company->is_demo || $company->status !== 'active') {
            $this->error('Нужна активная обычная компания с владельцем.');

            return self::FAILURE;
        }
        $context = app(TenantContext::class);
        $previous = $context->id();
        $previousUser = Auth::user();
        try {
            $context->set($company->id);
            Auth::setUser($owner);
            $loaded = DB::transaction(function () use ($company, $owner) {
                Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
                if (AuditLog::where('action', 'sample_storefront_loaded')->exists()) {
                    return false;
                }
                if (Storefront::exists()) {
                    throw new \RuntimeException('Витрина уже настроена. Существующие настройки не изменены.');
                }
                $location = InventoryLocation::where('kind', 'store')->where('status', 'active')->where('name', 'like', '[ТЕСТ]%')->firstOrFail();
                $shop = Storefront::create(['slug' => 'sample-'.$company->id, 'title' => $company->name.' · Магазин [ТЕСТ]', 'description' => 'Базовые вещи для вашего гардероба. Выберите размер, оформите заказ и заберите покупку в магазине. Это учебная витрина с вымышленными товарами и заказами.', 'enabled' => true, 'inventory_location_id' => $location->id, 'pickup_enabled' => true, 'delivery_enabled' => true, 'reservation_hours' => 48, 'pickup_instructions' => $location->name.' · Учебный адрес, не предназначен для посещения.']);
                $variants = app(InventoryQueryService::class)->variants($location->id)->where('sku', 'like', 'SAMPLE-%')->whereRaw('COALESCE(stock.on_hand,0)-COALESCE(stock.reserved,0) >= 5')->limit(4)->get();
                if ($variants->count() < 4) {
                    throw new \RuntimeException('Сначала загрузите retail:sample-data: нужны четыре SKU с остатками.');
                }
                $orders = app(OnlineOrderService::class);
                foreach ($variants as $i => $variant) {
                    $order = $orders->place($shop, [$variant->id => ['quantity' => 1, 'unit_price' => $variant->selling_price]], ['request_key' => (string) Str::uuid(), 'customer_name' => 'Покупатель онлайн '.($i + 1).' [ТЕСТ]', 'phone' => '+7000'.str_pad((string) $company->id, 4, '0', STR_PAD_LEFT).str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'email' => 'online-'.$company->id.'-'.$i.'@example.test', 'delivery_type' => $i % 2 ? 'delivery' : 'pickup', 'address' => '[ТЕСТ] Учебный адрес доставки', 'payment_method' => 'kaspi', 'note' => '[ТЕСТ] Вымышленный заказ для проверки интерфейса.', 'promo_code' => 'SAMPLE-MKT-0'], hash('sha256', 'sample-'.$company->id), ['utm_source' => 'instagram', 'utm_campaign' => 'sample-marketing-0'], ['utm_source' => 'instagram', 'utm_medium' => 'paid', 'utm_campaign' => 'sample-marketing-0']);
                    if ($i === 2) {
                        $orders->cancel($order);
                    }
                    if ($i === 3) {
                        $orders->complete($order, $owner->id);
                    }
                }
                app(AuditService::class)->record('sample_storefront_loaded', $company, [], ['fictional' => true, 'orders' => 4, 'reserved' => 2, 'cancelled' => 1, 'completed' => 1]);

                return true;
            }, 3);
            $this->info($loaded ? 'Добавлена витрина /shop/sample-'.$company->id.' и 4 учебных заказа.' : 'Учебная витрина уже загружена. Повторов нет.');

            return self::SUCCESS;
        } finally {
            $previous === null ? $context->clear() : $context->set($previous);
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
        }
    }
}
