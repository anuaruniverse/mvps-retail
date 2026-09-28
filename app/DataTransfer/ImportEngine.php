<?php

namespace App\DataTransfer;

use App\Models\Company;
use App\Models\Customer;
use App\Models\DataImport;
use App\Models\ImportRecord;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\MarketingCampaign;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\InventoryLockService;
use App\Services\InventoryService;
use App\Services\MarketingAttributionService;
use App\Services\MarketingSpendService;
use App\Support\IntegerMoney;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ImportEngine
{
    public function authorize(string $kind): void
    {
        abort_unless(isset(TransferSchema::TYPES[$kind]), 404);
        abort_unless(Auth::user() && (int) Auth::user()->company_id === app(TenantContext::class)->id(), 403);
        abort_unless(Auth::user()?->hasPermission(TransferSchema::TYPES[$kind][1]), 403);
    }

    public function mapping(DataImport $batch, array $mapping): array
    {
        $fields = TransferSchema::FIELDS[$batch->kind];
        $clean = [];
        foreach ($mapping as $field => $index) {
            if (! array_key_exists($field, $fields)) {
                $this->fail('Неизвестное поле сопоставления.');
            }
            if ($index === null || $index === '') {
                continue;
            }
            if (! is_scalar($index) || ! ctype_digit((string) $index) || ! array_key_exists((int) $index, $batch->payload['headers'])) {
                $this->fail('Выберите колонку из файла.');
            }
            $clean[$field] = (int) $index;
        }
        if (array_diff(TransferSchema::required($batch->kind), array_keys($clean))) {
            $this->fail('Сопоставьте все обязательные поля со звёздочкой.');
        }
        if (count(array_unique($clean)) !== count($clean)) {
            $this->fail('Одна колонка может использоваться только для одного поля.');
        }

        return $clean;
    }

    public function inspect(DataImport $batch, array $mapping): array
    {
        $this->authorize($batch->kind);
        abort_unless((int) $batch->company_id === app(TenantContext::class)->id(), 404);
        $mapping = $this->mapping($batch, $mapping);
        $groups = [];
        $errors = [];
        $seen = [];
        $duplicates = 0;
        $productShapes = [];
        $barcodes = [];
        $names = [];
        $stockPairs = [];
        $contacts = [];
        foreach ($batch->payload['rows'] as $source) {
            $line = $source['line'];
            $row = [];
            foreach (TransferSchema::FIELDS[$batch->kind] as $field => $label) {
                $row[$field] = isset($mapping[$field]) ? ($source['cells'][$mapping[$field]] ?? '') : '';
            }
            $row = array_map(fn ($value) => $value === '' ? null : $value, $row);
            $validation = Validator::make($row, $this->rules($batch->kind), [], TransferSchema::FIELDS[$batch->kind]);
            if ($validation->fails()) {
                $errors[] = ['line' => $line, 'message' => implode(' ', $validation->errors()->all())];

                continue;
            }
            try {
                foreach (['purchase_price', 'selling_price', 'unit_price', 'unit_cost', 'amount', 'discount'] as $field) {
                    if (array_key_exists($field, $row)) {
                        $row[$field] = Money::input(Money::minor($row[$field] ?? '0'));
                    }
                }
                if ($batch->kind === 'products') {
                    foreach (['reorder_point', 'safety_stock', 'lead_time_days'] as $field) {
                        $row[$field] = (string) ($row[$field] ?? 0);
                    }
                }
                $this->validateRelations($batch->kind, $row);
                $key = $batch->kind === 'products' ? $row['sku'] : $row['external_id'];
                $hash = $this->fingerprint($row);
                if ($batch->kind !== 'sales' && isset($seen[$key])) {
                    if ($seen[$key] !== $hash) {
                        $this->fail('Один идентификатор содержит разные данные.');
                    }
                    $duplicates++;

                    continue;
                }
                $seen[$key] = $hash;
                if ($batch->kind === 'products') {
                    $shape = $row['sku_base'].'|'.$row['size'].'|'.$row['color'];
                    if (isset($productShapes[$shape]) && $productShapes[$shape] !== $row['sku']) {
                        $this->fail('Размер и цвет модели повторяются с другим SKU.');
                    }
                    $productShapes[$shape] = $row['sku'];
                    if (isset($names[$row['sku_base']]) && $names[$row['sku_base']] !== $this->fingerprint(array_intersect_key($row, array_flip(['name', 'category_id', 'brand_id', 'season'])))) {
                        $this->fail('У одной модели разные названия, категории, бренды или сезоны.');
                    }
                    $names[$row['sku_base']] = $this->fingerprint(array_intersect_key($row, array_flip(['name', 'category_id', 'brand_id', 'season'])));
                    if ($row['barcode']) {
                        if (isset($barcodes[$row['barcode']]) && $barcodes[$row['barcode']] !== $row['sku']) {
                            $this->fail('Штрихкод повторяется для другого SKU.');
                        }
                        $barcodes[$row['barcode']] = $row['sku'];
                    }
                }
                if ($batch->kind === 'inventory') {
                    $pair = $row['location_id'].'|'.$row['sku'];
                    if (isset($stockPairs[$pair])) {
                        $this->fail('Начальный остаток SKU в одной локации указан дважды.');
                    }
                    $stockPairs[$pair] = true;
                }
                if ($batch->kind === 'customers') {
                    foreach (['phone', 'email'] as $field) {
                        if ($row[$field]) {
                            $contact = $field.'|'.mb_strtolower($row[$field]);
                            if (isset($contacts[$contact]) && $contacts[$contact] !== $key) {
                                $this->fail('Контакт повторяется у другого ID клиента в файле.');
                            }
                            $contacts[$contact] = $key;
                        }
                    }
                }
                $groups[$key][] = ['line' => $line, 'data' => $row];
            } catch (ValidationException $e) {
                $errors[] = ['line' => $line, 'message' => implode(' ', $e->validator->errors()->all())];
            }
        }
        $items = [];
        foreach ($groups as $key => $rows) {
            try {
                if ($batch->kind === 'sales') {
                    $this->validateSaleGroup($rows);
                }
                $data = array_column($rows, 'data');
                usort($data, fn ($a, $b) => strcmp($a['sku'] ?? '', $b['sku'] ?? ''));
                $hash = $this->fingerprint($data);
                $existing = ImportRecord::where('kind', $batch->kind)->where('external_id', (string) $key)->first();
                if ($existing && $existing->fingerprint !== $hash) {
                    $this->fail('Этот ID уже импортирован с другими данными. История не перезаписывается.');
                }
                $record = $existing?->record_id;
                if (! $record && $batch->kind === 'products') {
                    $record = ProductVariant::where('sku', $data[0]['sku'])->value('id');
                }
                if (! $record && $batch->kind === 'customers') {
                    $record = $this->customerMatch($data[0])?->id;
                }
                if (! $record && $batch->kind === 'inventory') {
                    $variant = ProductVariant::where('sku', $data[0]['sku'])->firstOrFail();
                    if (InventoryMovement::where('inventory_location_id', $data[0]['location_id'])->where('product_variant_id', $variant->id)->exists()) {
                        $this->fail('По SKU уже есть складская история в этой локации. Используйте инвентаризацию.');
                    }
                }
                $state = $record ? 'duplicated' : 'ready';
                if ($record) {
                    $duplicates += count($rows);
                }
                $items[] = ['external_id' => (string) $key, 'fingerprint' => $hash, 'rows' => $rows, 'state' => $state, 'record_id' => $record];
            } catch (ValidationException $e) {
                foreach ($rows as $row) {
                    $errors[] = ['line' => $row['line'], 'message' => implode(' ', $e->validator->errors()->all())];
                }
            }
        }

        return ['items' => $items, 'errors' => $errors, 'ready' => array_sum(array_map(fn ($i) => $i['state'] === 'ready' ? count($i['rows']) : 0, $items)), 'duplicated' => $duplicates, 'invalid' => count($errors), 'skipped' => $batch->payload['skipped'], 'imported' => 0];
    }

    public function confirm(DataImport $batch): DataImport
    {
        $this->authorize($batch->kind);
        abort_if(Auth::user()->company->is_demo, 403);

        return DB::transaction(function () use ($batch) {
            Company::whereKey(app(TenantContext::class)->id())->lockForUpdate()->firstOrFail();
            $batch = DataImport::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($batch->status === 'completed') {
                return $batch;
            }
            if ($batch->status !== 'validated' || $batch->expires_at->isPast() || ! $batch->payload) {
                $this->fail('Загрузите и проверьте файл заново: срок предварительного просмотра истёк.');
            }
            if ($batch->kind === 'inventory') {
                $locations = [];
                foreach ($batch->payload['rows'] as $row) {
                    $locations[] = (int) ($row['cells'][$batch->mapping['location_id']] ?? 0);
                }
                app(InventoryLockService::class)->lock($locations);
            }
            $review = $this->inspect($batch, $batch->mapping);
            if ($review['invalid']) {
                $this->fail('Данные изменились или содержат ошибки. Выполните проверку заново. '.$review['errors'][0]['message']);
            }
            foreach ($review['items'] as $item) {
                $record = $item['record_id'];
                if ($item['state'] === 'ready') {
                    $record = $this->apply($batch->kind, array_column($item['rows'], 'data'));
                    $review['imported'] += count($item['rows']);
                }
                ImportRecord::firstOrCreate(['kind' => $batch->kind, 'external_id' => $item['external_id']], ['fingerprint' => $item['fingerprint'], 'record_id' => $record]);
            }
            unset($review['items']);
            $batch->update(['status' => 'completed', 'result' => $review, 'payload' => null]);
            app(AuditService::class)->record('data_import_completed', $batch, [], ['kind' => $batch->kind] + array_intersect_key($review, array_flip(['imported', 'duplicated', 'invalid', 'skipped'])));

            return $batch;
        }, 3);
    }

    private function apply(string $kind, array $rows): int
    {
        $row = $rows[0];
        if ($kind === 'sales') {
            return app(HistoricalSalesImporter::class)->create($rows)->id;
        }
        if ($kind === 'products') {
            $catalog = app(CatalogService::class);
            $product = Product::where('sku_base', $row['sku_base'])->first();
            $product ??= $catalog->saveProduct(array_intersect_key($row, array_flip(['sku_base', 'name', 'category_id', 'brand_id', 'season'])) + ['status' => 'active']);
            $data = array_intersect_key($row, array_flip(['sku', 'size', 'color', 'barcode', 'purchase_price', 'selling_price', 'reorder_point', 'safety_stock', 'lead_time_days'])) + ['status' => 'active'];

            return $catalog->saveVariant($product, $data)->id;
        }
        if ($kind === 'customers') {
            return Customer::create(array_diff_key($row, ['external_id' => true]) + ['status' => 'active'])->id;
        }
        if ($kind === 'inventory') {
            $service = app(InventoryService::class);
            $document = $service->draft(['type' => 'receipt', 'source_location_id' => (int) $row['location_id'], 'document_date' => now(Auth::user()->company->timezone)->toDateString(), 'note' => 'Начальные остатки из импорта', 'items' => [['product_variant_id' => ProductVariant::where('sku', $row['sku'])->value('id'), 'quantity' => (int) $row['quantity'], 'purchase_price' => $row['unit_cost']]]]);

            return $service->post($document)->id;
        }

        return app(MarketingSpendService::class)->create($row + ['request_key' => self::requestKey($kind, $row['external_id'])])->id;
    }

    public static function requestKey(string $kind, string $id): string
    {
        $hash = hash('sha256', 'import:'.$kind.':'.$id);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-a'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
    }

    private function fingerprint(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['import' => $message]);
    }

    private function rules(string $kind): array
    {
        $tenant = app(TenantContext::class)->id();
        $exists = fn ($table) => ['nullable', 'integer', Rule::exists($table, 'id')->where('company_id', $tenant)];
        $money = ['required', 'regex:/^\d{1,9}(?:[.,]\d{1,2})?$/D'];
        $sku = ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/D'];
        $external = ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9._:\/-]+$/D'];
        $today = now(Auth::user()->company->timezone)->toDateString();

        return match ($kind) {
            'products' => ['sku_base' => $sku, 'sku' => $sku, 'name' => ['required', 'string', 'max:160'], 'size' => ['required', 'string', 'max:32'], 'color' => ['required', 'string', 'max:64'], 'purchase_price' => $money, 'selling_price' => $money, 'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/D'], 'category_id' => $exists('categories'), 'brand_id' => $exists('brands'), 'season' => ['nullable', 'string', 'max:80'], 'reorder_point' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'safety_stock' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365']],
            'customers' => ['external_id' => $external, 'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{6,30}$/'], 'email' => ['nullable', 'email', 'max:255'], 'birthday' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today], 'gender' => ['nullable', Rule::in(['female', 'male', 'unspecified'])]],
            'inventory' => ['external_id' => $external, 'location_id' => ['required', ...$exists('inventory_locations')], 'sku' => $sku, 'quantity' => ['required', 'integer', 'min:1', 'max:1000000'], 'unit_cost' => $money],
            'sales' => ['external_id' => $external, 'sold_at' => ['required', 'date_format:Y-m-d H:i:s'], 'location_id' => ['required', ...$exists('inventory_locations')], 'salesperson_id' => ['required', ...$exists('users')], 'customer_id' => $exists('customers'), 'sku' => $sku, 'quantity' => ['required', 'integer', 'min:1', 'max:1000000'], 'unit_price' => $money, 'unit_cost' => $money, 'discount' => ['nullable', 'regex:/^\d{1,9}(?:[.,]\d{1,2})?$/D'], 'payment_method' => ['required', Rule::in(['cash', 'card', 'mixed'])], 'campaign_id' => $exists('marketing_campaigns')],
            'marketing_spend' => ['external_id' => $external, 'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today], 'channel_id' => ['required', ...$exists('marketing_channels')], 'campaign_id' => $exists('marketing_campaigns'), 'amount' => $money, 'note' => ['nullable', 'string', 'max:500']],
        };
    }

    private function validateRelations(string $kind, array $r): void
    {
        if ($kind === 'products') {
            $p = Product::withTrashed()->where('sku_base', $r['sku_base'])->first();
            if ($p && ($p->trashed() || $p->status !== 'active' || $p->name !== $r['name'])) {
                $this->fail('Модель архивна, удалена или имеет другое название.');
            }
            $v = ProductVariant::where('sku', $r['sku'])->first();
            if ($v && (! $p || $v->product_id !== $p->id || $v->size !== $r['size'] || $v->color !== $r['color'])) {
                $this->fail('SKU принадлежит другой модели, размеру или цвету.');
            }
            if ($p && ProductVariant::where('product_id', $p->id)->where('size', $r['size'])->where('color', $r['color'])->where('sku', '<>', $r['sku'])->exists()) {
                $this->fail('Размер и цвет уже заняты другим SKU.');
            }
            if ($r['barcode'] && ProductVariant::where('barcode', $r['barcode'])->where('sku', '<>', $r['sku'])->exists()) {
                $this->fail('Штрихкод уже используется.');
            }
        }
        if (in_array($kind, ['inventory', 'sales'], true)) {
            $v = ProductVariant::with('product')->where('sku', $r['sku'])->first();
            if (! $v || ! $v->product || ($kind === 'inventory' && ($v->status !== 'active' || $v->product->status !== 'active'))) {
                $this->fail('SKU не найден или недоступен.');
            }
            $location = InventoryLocation::with('store')->find($r['location_id']);
            if (! $location || $location->status !== 'active' || ($kind === 'sales' && ($location->kind !== 'store' || $location->store?->status !== 'active'))) {
                $this->fail('Выберите доступный магазин/склад; продажи требуют магазин.');
            }
        }
        if ($kind === 'sales') {
            $person = User::where('company_id', app(TenantContext::class)->id())->find($r['salesperson_id']);
            if (! $person?->hasPermission('manage_sales')) {
                $this->fail('У сотрудника нет права продаж.');
            }
            $date = CarbonImmutable::parse($r['sold_at'], Auth::user()->company->timezone);
            if ($date->isFuture() || $date->year < 2000 || $date->format('Y-m-d H:i:s') !== $r['sold_at']) {
                $this->fail('Дата продажи должна быть между 2000 годом и текущим моментом.');
            }
            if (Money::minor($r['discount']) > Money::minor($r['unit_price']) * (int) $r['quantity']) {
                $this->fail('Скидка больше суммы строки.');
            }
            app(MarketingAttributionService::class)->resolve(['campaign_id' => $r['campaign_id']], $date->toDateString());
        }
        if ($kind === 'marketing_spend' && $r['campaign_id']) {
            if (MarketingCampaign::findOrFail($r['campaign_id'])->channel_id !== (int) $r['channel_id']) {
                $this->fail('Кампания принадлежит другому каналу.');
            }
        }
        if ($kind === 'customers') {
            $this->customerMatch($r);
        }
    }

    private function customerMatch(array $r): ?Customer
    {
        $phone = $r['phone'] ? Customer::where('phone', $r['phone'])->first() : null;
        $email = $r['email'] ? Customer::where('email', $r['email'])->first() : null;
        if ($phone && $email && $phone->id !== $email->id) {
            $this->fail('Телефон и email относятся к разным клиентам.');
        }

        return $phone ?? $email;
    }

    private function validateSaleGroup(array $rows): void
    {
        $seen = [];
        $subtotal = 0;
        $cogs = 0;
        $first = $rows[0]['data'];
        foreach ($rows as $row) {
            $r = $row['data'];
            foreach (['sold_at', 'location_id', 'salesperson_id', 'customer_id', 'payment_method', 'campaign_id'] as $field) {
                if ($r[$field] !== $first[$field]) {
                    $this->fail('Строки одного чека имеют разные реквизиты.');
                }
            }
            if (isset($seen[$r['sku']])) {
                $this->fail('Объедините повторный SKU в одну строку чека.');
            }
            $seen[$r['sku']] = true;
            try {
                $subtotal = IntegerMoney::add($subtotal, IntegerMoney::multiply(Money::minor($r['unit_price']), (int) $r['quantity']));
                $cogs = IntegerMoney::add($cogs, IntegerMoney::multiply(Money::minor($r['unit_cost']), (int) $r['quantity']));
            } catch (\OverflowException) {
                $this->fail('Сумма чека превышает допустимый диапазон.');
            }

        }
    }
}
