@extends('layouts.app')
@section('title','Аналитика продавцов — MVPs Retail')
@section('content')
@include('analytics.nav')
<h1 class="text-3xl font-semibold mb-3">Продавцы: результат каждой продажи</h1><p class="text-sm text-gray-500 mb-7">Выручка вместе с прибылью, скидками, возвратами и составом корзины.</p>
@include('analytics.filter')
<div class="bg-white border rounded-2xl overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="p-4">Продавец</th><th class="p-4">Выручка</th><th class="p-4">Прибыль</th><th class="p-4">Продаж / средний чек</th><th class="p-4">Выданные скидки</th><th class="p-4">Возвраты</th><th class="p-4">Товаров в чеке</th></tr></thead><tbody class="divide-y">
@forelse($rows as $row)
<tr><td class="p-4 min-w-48 font-semibold">{{ $row->name }}</td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->revenue) }}</td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->profit) }}</td><td class="p-4 whitespace-nowrap">{{ $row->transactions }}<p class="text-xs text-gray-500 mt-1">{{ $row->transactions ? App\Support\Money::format(intdiv($row->revenue,$row->transactions)) : '—' }}</p></td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->discount) }}</td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->refunded) }}<p class="text-xs text-gray-500 mt-1">{{ $row->units_returned }} шт.</p></td><td class="p-4">{{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::ratio($row->units_sold,$row->transactions,100)) }}</td></tr>
@empty
<tr><td colspan="7" class="p-10 text-gray-500 text-center">Продавцов пока нет.</td></tr>
@endforelse

</tbody></table></div><div class="mt-6">{{ $rows->links() }}</div><p class="text-xs text-gray-500 mt-6">Возвраты относятся к продавцу исходной продажи, независимо от того, кто оформил возврат. Скидки — выданные скидки исходных чеков периода. Товаров в чеке = проданные единицы / исходные продажи, до возвратов. История сотрудников с отозванным правом продаж сохраняется.</p>
@endsection
