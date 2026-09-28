@extends('layouts.app')
@section('title',($dimension === 'size' ? 'Размерная кривая' : 'Цвета и спрос').' — MVPs Retail')
@section('content')
@include('analytics.nav')
<h1 class="text-3xl font-semibold mb-3">{{ $dimension==='size' ? 'Размерная кривая' : 'Цвета и спрос' }}</h1><p class="text-sm text-gray-500 mb-7">Какие варианты выбирают покупатели и где запас ограничивает продажи.</p>
@include('analytics.filter')
<div class="bg-white border rounded-2xl overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="p-4">{{ $dimension==='size' ? 'Размер' : 'Цвет' }}</th><th class="p-4">Продано / возврат</th><th class="p-4">Доля спроса</th><th class="p-4">Выручка / прибыль</th><th class="p-4">Остаток / стоимость</th><th class="p-4">Без наличия, SKU-дни</th></tr></thead><tbody class="divide-y">
@forelse($rows as $row)
<tr><td class="p-4 min-w-32 font-semibold">{{ $row->dimension }}</td><td class="p-4">{{ $row->units_sold }} / {{ $row->units_returned }}</td><td class="p-4">{{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::ratio($row->units_sold,$totalUnits),'%') }}<span class="report-share-track" aria-hidden="true"><span style="width:{{ max(0,min(100,App\Support\AnalyticsNumbers::ratio($row->units_sold,$totalUnits,100) ?? 0)) }}%"></span></span></td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->revenue) }}<p class="text-xs text-gray-500 mt-1">{{ App\Support\Money::format($row->profit) }}</p></td><td class="p-4 whitespace-nowrap">{{ $row->on_hand }} шт.<p class="text-xs text-gray-500 mt-1">{{ App\Support\Money::format($row->stock_value) }}</p></td><td class="p-4 whitespace-nowrap">{{ $row->stockout_days }} / {{ $row->sku_days }}<p class="text-xs text-gray-500 mt-1">{{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::ratio($row->stockout_days,$row->sku_days),'%') }}</p></td></tr>
@empty
<tr><td colspan="6" class="p-10 text-gray-500 text-center">Нет данных по вариантам.</td></tr>
@endforelse

</tbody></table></div><div class="mt-6">{{ $rows->links() }}</div><p class="text-xs text-gray-500 mt-6">Доля спроса — доля проданных единиц до возвратов. Размер/цвет продаж берётся из снимка чека, остатки — из текущего каталога. SKU-день без наличия: активный сейчас SKU с доступным остатком ≤0 на конец местного дня, с даты создания SKU; сегодня — на текущий момент. Это дневные наблюдения, не число внутридневных перебоев. При фильтре магазина наблюдается запас этого магазина; без фильтра — запас компании.</p>
@endsection
