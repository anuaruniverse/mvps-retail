@php($average=$summary['transactions'] ? intdiv($summary['revenue'],$summary['transactions']) : null)
<div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-7">
@foreach(['Выручка после возвратов'=>$summary['revenue'],'Валовая прибыль'=>$summary['profit'],'Себестоимость после возвратов'=>$summary['cogs']] as $label=>$amount)
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">{{ $label }}</p><p class="text-2xl font-semibold">{{ App\Support\Money::format($amount) }}</p></div>
@endforeach

<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">Маржа</p><p class="text-2xl font-semibold">{{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::ratio($summary['profit'],$summary['revenue']),'%') }}</p></div>
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">Продаж</p><p class="text-2xl font-semibold">{{ $summary['transactions'] }}</p></div>
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">Средний чек после возвратов</p><p class="text-2xl font-semibold">{{ $average === null ? '—' : App\Support\Money::format($average) }}</p></div>
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">Стоимость склада сейчас</p><p class="text-2xl font-semibold">{{ App\Support\Money::format($stock['stock_value']) }}</p></div>
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">Возвраты за период</p><p class="text-2xl font-semibold">{{ App\Support\Money::format($summary['refunded']) }}</p><p class="text-xs text-gray-500 mt-2">{{ $summary['units_returned'] }} шт.</p></div>
</div>
