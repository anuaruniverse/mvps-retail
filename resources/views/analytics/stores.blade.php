@extends('layouts.app')
@section('title','Аналитика магазинов — MVPs Retail')
@section('content')
@include('analytics.nav')
<h1 class="text-3xl font-semibold mb-7">Магазины: выручка, прибыль и остатки</h1>
@include('analytics.filter')
<div class="bg-white border rounded-2xl overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="p-4">Магазин</th><th class="p-4">Выручка</th><th class="p-4">Прибыль</th><th class="p-4">Продаж / средний чек</th><th class="p-4">Стоимость склада</th><th class="p-4">Залежавшиеся позиции</th><th class="p-4">Рост выручки</th></tr></thead><tbody class="divide-y">
@forelse($rows as $row)
<tr><td class="p-4 min-w-48"><a class="text-green-800 underline font-semibold" href="{{ route('analytics.store',['store'=>$row->id,'from'=>$period->from,'to'=>$period->to]) }}">{{ $row->name }}</a><p class="text-xs text-gray-500 mt-1">{{ $row->status==='active' ? 'Активный' : 'Неактивный' }}</p></td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->revenue) }}</td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->profit) }}</td><td class="p-4 whitespace-nowrap">{{ $row->transactions }}<p class="text-xs text-gray-500 mt-1">{{ $row->transactions ? App\Support\Money::format(intdiv($row->revenue,$row->transactions)) : '—' }}</p></td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->stock_value) }}</td><td class="p-4">{{ $row->dead_positions }}</td><td class="p-4 whitespace-nowrap">{{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::change($row->revenue,$row->previous_revenue),'%') }}<p class="text-xs text-gray-500 mt-1">Ранее {{ App\Support\Money::format($row->previous_revenue) }}</p></td></tr>
@empty
<tr><td colspan="7" class="p-10 text-gray-500 text-center">Магазины ещё не созданы.</td></tr>
@endforelse

</tbody></table></div><div class="mt-6">{{ $rows->links() }}</div><p class="text-xs text-gray-500 mt-6">Рост сравнивается с предшествующим периодом такой же длины. Нулевые магазины и сохранённая история неактивных магазинов включены. Откройте магазин для отчёта по товарам и продавцам.</p>
@endsection
