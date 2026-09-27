@extends('layouts.app')
@section('title',($mode === 'low' ? 'Мало товара' : 'Залежавшийся товар').' — MVPs Retail')
@section('content')
@include('analytics.nav')
<h1 class="text-3xl font-semibold mb-3">{{ $mode==='low' ? 'Мало товара' : 'Залежавшийся товар' }}</h1><p class="text-sm text-gray-500 mb-7">{{ $mode==='low' ? 'Доступный остаток по каждому магазину и складу, включая нулевые позиции.' : 'Товар есть в наличии, но спрос не подтверждён продажами за заданный срок.' }}</p>
@include('analytics.filter')
<div class="bg-white border rounded-2xl overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="p-4">Товар / SKU</th><th class="p-4">Место хранения</th><th class="p-4">{{ $mode==='low' ? 'Доступно / резерв' : 'В наличии' }}</th>@if($mode==='low')<th class="p-4">Порог / страховой запас</th><th class="p-4">Срок поставки</th>@else
<th class="p-4">Стоимость / розничная оценка</th><th class="p-4">Без продаж</th>@endif

</tr></thead><tbody class="divide-y">
@forelse($rows as $row)
<tr><td class="p-4 min-w-64">{{ $row->product_name }}<p class="text-xs text-gray-500 mt-1">{{ $row->sku }} · {{ $row->size }} / {{ $row->color }}{{ $row->status==='archived' ? ' · Архив' : '' }}</p></td><td class="p-4 min-w-48">{{ $row->location_name }}<p class="text-xs text-gray-500 mt-1">{{ $row->kind==='store' ? 'Магазин' : 'Склад' }}{{ $row->location_status==='inactive' ? ' · Неактивен' : '' }}</p></td><td class="p-4">{{ $mode==='low' ? $row->available : $row->on_hand }}@if($mode==='low')<p class="text-xs text-gray-500 mt-1">В резерве {{ $row->reserved }}</p>@endif

</td>
@if($mode==='low')
<td class="p-4">{{ $row->reorder_point }} / {{ $row->safety_stock }}</td><td class="p-4 whitespace-nowrap">{{ $row->lead_time_days }} дн.</td>
@else

@php($reference=$row->last_sale_at ?? $row->first_stock_at)
<td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->stock_value) }}<p class="text-xs text-gray-500 mt-1">Розничная {{ App\Support\Money::format(App\Support\IntegerMoney::multiply($row->selling_price,$row->on_hand)) }}</p></td><td class="p-4 whitespace-nowrap">{{ $reference ? max(0,(int)Carbon\CarbonImmutable::parse($reference,'UTC')->diffInDays($period->asOf)) : '—' }} дн.<p class="text-xs text-gray-500 mt-1">{{ $row->last_sale_at ? 'После последней продажи' : 'С первого поступления' }}</p></td>
@endif

</tr>
@empty
<tr><td colspan="5" class="p-10 text-gray-500 text-center">Нет позиций по выбранным условиям.</td></tr>
@endforelse

</tbody></table></div><div class="mt-6">{{ $rows->links() }}</div>
<p class="text-xs text-gray-500 mt-6">@if($mode==='low')Показываются активные товары и места хранения с порогом >0 и доступным остатком ≤ порога. Настройки порога, страхового запаса и срока поставки находятся в карточке варианта.@else
Порог: {{ $company->analytics_dead_days }} дней. Для магазина учитываются продажи в этом магазине; для склада — продажи SKU по компании. Архив и неактивные места включены, если там остался товар. Розничная оценка использует текущую цену каталога; учётная стоимость берётся из ledger.@endif

Выбранные даты не меняют текущий список складских рисков.</p>
@endsection
