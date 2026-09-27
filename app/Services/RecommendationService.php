<?php

namespace App\Services;

use App\Models\Company;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Support\IntegerMoney;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Read-only proposals. Quantities are allocated within one SKU before display filters. */
class RecommendationService
{
    public const DAYS = 30;

    public const TYPES = ['TRANSFER' => 'Переместить', 'REORDER' => 'Пополнить', 'DEAD_STOCK' => 'Залежавшийся товар', 'DISCOUNT' => 'Рассмотреть скидку', 'DO_NOT_REORDER' => 'Не закупать'];

    public function evaluate(Collection $variants, Company $company, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now('UTC');
        $end = $asOf->timezone($company->timezone)->startOfDay()->utc();
        $start = $end->timezone($company->timezone)->subDays(self::DAYS)->utc();
        $ids = $variants->pluck('id');
        $locations = InventoryLocation::where('status', 'active')->where(fn ($q) => $q->where('kind', 'warehouse')->orWhereHas('store', fn ($s) => $s->where('status', 'active')))->orderBy('id')->get()->keyBy('id');
        $stock = InventoryMovement::whereIn('product_variant_id', $ids)->where('created_at', '<=', $asOf)->whereIn('inventory_location_id', $locations->keys())
            ->select('product_variant_id', 'inventory_location_id')->selectRaw("SUM(quantity) as on_hand, SUM(reserved_quantity) as reserved, SUM(cost_total) as stock_value, MIN(CASE WHEN quantity>0 THEN created_at END) as first_stock, MAX(CASE WHEN quantity<0 THEN created_at END) as last_outgoing, SUM(CASE WHEN created_at < ? THEN quantity ELSE 0 END) as opening, SUM(CASE WHEN created_at >= ? AND created_at < ? AND quantity>0 AND type<>'return' THEN quantity ELSE 0 END) as inbound", [$start, $start, $end])->groupBy('product_variant_id', 'inventory_location_id')->get()->keyBy(fn ($r) => $r->product_variant_id.':'.$r->inventory_location_id);
        $sales = SaleItem::join('sales as s', fn ($j) => $j->on('s.id', '=', 'sale_items.sale_id')->on('s.company_id', '=', 'sale_items.company_id'))->where('s.status', 'completed')->whereIn('sale_items.product_variant_id', $ids)->where('s.sold_at', '<=', $asOf)
            ->select('sale_items.product_variant_id', 's.inventory_location_id')->selectRaw('MAX(s.sold_at) as last_sale, SUM(CASE WHEN s.sold_at >= ? AND s.sold_at < ? THEN sale_items.quantity ELSE 0 END) as units', [$start, $end])->groupBy('sale_items.product_variant_id', 's.inventory_location_id')->get()->keyBy(fn ($r) => $r->product_variant_id.':'.$r->inventory_location_id);
        $returns = SaleReturnItem::join('sale_returns as r', fn ($j) => $j->on('r.id', '=', 'sale_return_items.sale_return_id')->on('r.company_id', '=', 'sale_return_items.company_id'))->join('sale_items as i', fn ($j) => $j->on('i.id', '=', 'sale_return_items.sale_item_id')->on('i.company_id', '=', 'sale_return_items.company_id'))->join('sales as s', fn ($j) => $j->on('s.id', '=', 'r.sale_id')->on('s.id', '=', 'i.sale_id')->on('s.company_id', '=', 'r.company_id'))->where('r.status', 'completed')->where('r.returned_at', '>=', $start)->where('r.returned_at', '<', $end)->whereIn('i.product_variant_id', $ids)->select('i.product_variant_id', 's.inventory_location_id')->selectRaw('SUM(sale_return_items.quantity) as units')->groupBy('i.product_variant_id', 's.inventory_location_id')->get()->keyBy(fn ($r) => $r->product_variant_id.':'.$r->inventory_location_id);
        $suggestions = [];
        foreach ($variants as $variant) {
            $rows = [];
            foreach ($locations as $location) {
                $key = $variant->id.':'.$location->id;
                $balance = $stock->get($key);
                $activity = $sales->get($key);
                if (! $balance && ! $activity) {
                    continue;
                } // No evidence that this SKU belongs in this location.
                $sold = (int) ($activity?->units ?? 0);
                $returned = (int) ($returns->get($key)?->units ?? 0);
                $net = max(0, $sold - $returned);
                $available = max(0, (int) ($balance?->on_hand ?? 0) - (int) ($balance?->reserved ?? 0));
                $lead = (int) $variant->lead_time_days;
                $safety = (int) $variant->safety_stock;
                $target = intdiv(IntegerMoney::multiply($net, $lead) + self::DAYS - 1, self::DAYS) + $safety;
                $last = $location->kind === 'warehouse' ? ($balance?->last_outgoing ?? $balance?->first_stock) : ($activity?->last_sale ?? $balance?->first_stock);
                $age = $last ? max(0, (int) CarbonImmutable::parse($last, 'UTC')->timezone($company->timezone)->startOfDay()->diffInDays($asOf->timezone($company->timezone)->startOfDay())) : null;
                $denominator = max(0, (int) ($balance?->opening ?? 0)) + (int) ($balance?->inbound ?? 0);
                $sellThrough = $denominator ? min(100, IntegerMoney::portion(100, min($net, $denominator), $denominator)) : null;
                $rows[$location->id] = ['variant_id' => $variant->id, 'product_id' => $variant->product_id, 'name' => $variant->product->name, 'sku' => $variant->sku, 'size' => $variant->size, 'color' => $variant->color, 'location_id' => $location->id, 'location' => $location->name, 'kind' => $location->kind, 'available' => $available, 'on_hand' => (int) ($balance?->on_hand ?? 0), 'reserved' => (int) ($balance?->reserved ?? 0), 'stock_value' => (int) ($balance?->stock_value ?? 0), 'sold' => $sold, 'returned' => $returned, 'net' => $net, 'target' => $target, 'lead' => $lead, 'safety' => $safety, 'age' => $age, 'sell_through' => $sellThrough, 'season' => $variant->product->season, 'source_id' => null, 'source' => null, 'quantity' => 0, 'discount' => null, 'suggested_price' => null];
            }
            // Protect each donor's own lead-time demand and safety stock. Allocate once across all recipients.
            $spare = [];
            foreach ($rows as $id => $row) {
                $spare[$id] = max(0, $row['available'] - $row['target']);
            }
            $receivers = array_filter($rows, fn ($r) => $r['kind'] === 'store' && $r['net'] > 0 && $r['available'] < $r['target']);
            uasort($receivers, fn ($a, $b) => ($b['net'] <=> $a['net']) ?: ($a['location_id'] <=> $b['location_id']));
            $outgoing = [];
            foreach ($receivers as $id => $row) {
                $need = $row['target'] - $row['available'];
                $donors = array_filter($rows, fn ($donor) => $donor['location_id'] !== $id && $donor['net'] < $row['net']);
                uasort($donors, fn ($a, $b) => ($a['net'] <=> $b['net']) ?: ($a['location_id'] <=> $b['location_id']));
                foreach ($donors as $donorId => $donor) {
                    $quantity = min($need, $spare[$donorId]);
                    if (! $quantity) {
                        continue;
                    }
                    $suggestions[] = array_replace($row, ['type' => 'TRANSFER', 'source_id' => $donorId, 'source' => $donor['location'], 'quantity' => $quantity, 'reason' => 'Спрос здесь выше: '.$row['net'].' против '.$donor['net'].' шт. за 30 дней. У источника остаётся запас на срок поставки и страховой остаток.']);
                    $spare[$donorId] -= $quantity;
                    $need -= $quantity;
                    $outgoing[$donorId] = true;
                    if (! $need) {
                        break;
                    }
                }
                if ($need) {
                    $suggestions[] = array_replace($row, ['type' => 'REORDER', 'quantity' => $need, 'reason' => 'Целевой запас '.$row['target'].' шт. = округление вверх ('.$row['net'].' / 30 × '.$row['lead'].') + '.$row['safety'].'. Учтены доступные остатки и предложенные перемещения.']);
                }
            }
            foreach ($rows as $id => $row) {
                if ($row['available'] <= 0) {
                    continue;
                }
                $dead = $row['age'] !== null && $row['age'] >= (int) $company->analytics_dead_days;
                if ($dead) {
                    $suggestions[] = array_replace($row, ['type' => 'DEAD_STOCK', 'quantity' => $row['available'], 'reason' => ($row['kind'] === 'store' ? 'Нет продаж' : 'Нет расходных движений').' '.$row['age'].' дней при пороге '.$company->analytics_dead_days.'. Проверьте выкладку, спрос и состав остатков.']);
                }
                if ($row['kind'] !== 'store') {
                    continue;
                }
                if (($row['net'] === 0 && ($row['age'] ?? 0) >= 14) || ($row['target'] > 0 && $row['available'] >= $row['target'] * 2)) {
                    $suggestions[] = array_replace($row, ['type' => 'DO_NOT_REORDER', 'reason' => $row['net'] === 0 ? 'За последние 30 полных дней нет положительных net-продаж. Сначала проверьте спрос.' : 'Доступный остаток минимум вдвое выше расчётного запаса. Новая закупка пока не требуется.']);
                }
                // A transfer proposal takes precedence over a price cut for the donor SKU/location.
                if (isset($outgoing[$id]) || $row['available'] < max(2, $row['safety']) || ($row['age'] ?? 0) < max(14, intdiv((int) $company->analytics_dead_days, 2)) || $row['sell_through'] === null || $row['sell_through'] >= 20 || $row['stock_value'] <= 0 || $row['on_hand'] <= 0) {
                    continue;
                }
                $offSeason = $this->offSeason($row['season'], $asOf->timezone($company->timezone)->month);
                $unitCost = intdiv($row['stock_value'], $row['on_hand']) + (int) ($row['stock_value'] % $row['on_hand'] > 0);
                foreach (($dead || $offSeason === true) ? [20, 10] : [10] as $discount) {
                    $price = IntegerMoney::portion($variant->selling_price, 100 - $discount, 100);
                    if (IntegerMoney::portion($price, 80, 100) < $unitCost) {
                        continue;
                    } // At least 20% merchandise margin, before other expenses.
                    $seasonText = $offSeason === null ? 'Сезон не распознан; он не влияет на процент.' : ($offSeason ? 'Указанный сезон завершён для текущего календарного периода.' : 'Текущий календарный сезон.');
                    $suggestions[] = array_replace($row, ['type' => 'DISCOUNT', 'quantity' => $row['available'], 'discount' => $discount, 'suggested_price' => $price, 'reason' => 'Нет продаж '.$row['age'].' дней; sell-through '.$row['sell_through'].'%. '.$seasonText.' После скидки расчётная товарная маржа не ниже 20%, без операционных расходов.']);
                    break;
                }
            }
        }
        $priority = array_flip(array_keys(self::TYPES));
        usort($suggestions, fn ($a, $b) => ($priority[$a['type']] <=> $priority[$b['type']]) ?: ($b['stock_value'] <=> $a['stock_value']) ?: strcmp($a['sku'], $b['sku']) ?: ($a['location_id'] <=> $b['location_id']));

        return ['suggestions' => $suggestions, 'from' => $start->timezone($company->timezone)->toDateString(), 'to' => $end->timezone($company->timezone)->subDay()->toDateString(), 'asOf' => $asOf];
    }

    private function offSeason(?string $season, int $month): ?bool
    {
        $value = mb_strtolower(trim($season ?? ''));
        $seasons = ['зима' => [12, 1, 2], 'winter' => [12, 1, 2], 'весна' => [3, 4, 5], 'spring' => [3, 4, 5], 'лето' => [6, 7, 8], 'summer' => [6, 7, 8], 'осень' => [9, 10, 11], 'autumn' => [9, 10, 11], 'fall' => [9, 10, 11]];

        return isset($seasons[$value]) ? ! in_array($month, $seasons[$value]) : null;
    }
}
