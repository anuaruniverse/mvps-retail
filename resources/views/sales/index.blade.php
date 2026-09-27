@extends('layouts.app')
@section('content')
@include('sales.nav')
<h1 class="text-3xl font-semibold mb-7">История продаж</h1>
<div class="bg-white border rounded-2xl overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="p-4">Продажа</th><th class="p-4">Магазин / продавец</th><th class="p-4">Покупатель</th><th class="p-4">Сумма после возвратов</th></tr></thead><tbody class="divide-y">@forelse($sales as $sale)<tr><td class="p-4 whitespace-nowrap"><a class="underline text-green-800" href="{{ route('sales.show',$sale) }}">#{{ $sale->id }}</a><p class="text-xs text-gray-500 mt-1">{{ $sale->sold_at->timezone(auth()->user()->company->timezone)->format('d.m.Y H:i') }}</p></td><td class="p-4">{{ $sale->store->name }}<p class="text-xs text-gray-500">{{ $sale->salesperson->name }}</p></td><td class="p-4">{{ $sale->customer?->name ?? 'Без покупателя' }}</td><td class="p-4 whitespace-nowrap font-semibold">{{ App\Support\Money::format($sale->total - ($sale->returns_sum_amount ?? 0)) }}</td></tr>@empty<tr><td colspan="4" class="p-10 text-center text-gray-500">Пока нет продаж. Оформите первую в POS.</td></tr>@endforelse
</tbody></table></div><div class="mt-6">{{ $sales->links() }}</div>
@endsection
