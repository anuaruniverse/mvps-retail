@extends('layouts.app')
@section('title',$store->name.' — MVPs Retail')
@section('content')
@include('analytics.nav')
<h1 class="text-3xl font-semibold mb-7">{{ $store->name }}</h1>
@include('analytics.filter')
@include('analytics.kpis')
<div class="bg-white border rounded-2xl p-5 mb-7"><p class="text-sm">Изменение выручки: {{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::change($summary['revenue'],$previous['revenue']),'%') }} · Предыдущий период: {{ App\Support\Money::format($previous['revenue']) }}</p></div>
<section class="bg-white border rounded-2xl p-5 mb-7"><h2 class="text-xl font-semibold mb-4">Товары по прибыли</h2>@include('analytics.top-products')</section>
<section class="bg-white border rounded-2xl p-5"><h2 class="text-xl font-semibold mb-4">Продавцы магазина</h2><div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead class="text-xs text-gray-500"><tr><th class="p-3">Продавец</th><th class="p-3">Выручка</th><th class="p-3">Прибыль</th><th class="p-3">Продаж</th></tr></thead><tbody>@forelse($people as $person)<tr class="border-t"><td class="p-3 min-w-48">{{ $person->name }}</td><td class="p-3 whitespace-nowrap">{{ App\Support\Money::format($person->revenue) }}</td><td class="p-3 whitespace-nowrap">{{ App\Support\Money::format($person->profit) }}</td><td class="p-3">{{ $person->transactions }}</td></tr>@empty<tr><td colspan="4" class="p-5 text-gray-500">Нет операций продавцов за период.</td></tr>@endforelse

</tbody></table></div></section>
@endsection
