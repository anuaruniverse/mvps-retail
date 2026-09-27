@extends('layouts.app')
@section('content')
<div class="flex flex-wrap justify-between gap-4 mb-7"><div><h1 class="text-3xl font-semibold">{{ $customer->name }}</h1><p class="text-sm text-gray-500 mt-3 break-words">{{ $customer->phone }} {{ $customer->email }} · {{ $metrics['segment'] }} · {{ $customer->status === 'active' ? 'Активный' : 'Архив' }}</p></div>@can('update',$customer)<a class="border rounded-xl bg-white px-5 py-3 text-sm self-start" href="{{ route('customers.edit',$customer) }}">Редактировать</a>@endcan
</div>
<div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">@foreach(['Выручка / LTV'=>$metrics['revenue'],'Валовая прибыль'=>$metrics['profit'],'Средний чек'=>$metrics['average']] as $label=>$amount)<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">{{ $label }}</p><p class="text-2xl font-semibold">{{ App\Support\Money::format($amount) }}</p></div>@endforeach
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">Покупок</p><p class="text-2xl font-semibold">{{ $metrics['purchases'] }}</p></div></div>
<div class="bg-white border rounded-2xl p-5 mt-6 grid sm:grid-cols-2 gap-4 text-sm">@foreach(['first'=>'Первая покупка','last'=>'Последняя покупка'] as $key=>$label)<p>{{ $label }}: {{ $metrics[$key] ? Illuminate\Support\Carbon::parse($metrics[$key],'UTC')->timezone(auth()->user()->company->timezone)->format('d.m.Y H:i') : 'Нет покупок' }}</p>@endforeach
<p>Первый источник: {{ $customer->first_source ?? 'Не указан' }}</p><p>Последний источник: {{ $customer->last_source ?? 'Не указан' }}</p><p>Первая кампания: {{ $customer->first_campaign ?? 'Не указана' }}</p><p>Последняя кампания: {{ $customer->last_campaign ?? 'Не указана' }}</p></div>
<div class="bg-white border rounded-2xl p-5 mt-6 text-sm"><h2 class="font-semibold mb-3">UTM из известных ссылок</h2>
@foreach(['Первое касание'=>$firstTouch,'Последнее касание'=>$lastTouch] as $label=>$touch)
<p class="mb-3 break-words">{{ $label }}: {{ $touch ? implode(' / ',array_filter([$touch->utm_source,$touch->utm_medium,$touch->utm_campaign,$touch->utm_content])) : 'Не зафиксировано' }}</p>
@endforeach
<p class="text-xs text-gray-500">Записываются только явно переданные UTM при покупке. Это история касаний; повторная покупка не приписывается предыдущей кампании автоматически.</p></div>
<h2 class="text-xl font-semibold mt-8 mb-4">Покупки</h2><div class="bg-white border rounded-2xl divide-y">@forelse($sales as $sale)<div class="p-5 flex flex-wrap justify-between gap-3"><div>@if(auth()->user()->hasPermission('manage_sales'))<a class="text-green-800 underline" href="{{ route('sales.show',$sale) }}">Продажа #{{ $sale->id }}</a>@else
<span>Продажа #{{ $sale->id }}</span>@endif
<p class="text-xs text-gray-500 mt-1">{{ $sale->store->name }} · {{ $sale->sold_at->timezone(auth()->user()->company->timezone)->format('d.m.Y') }}</p></div><p class="font-semibold">{{ App\Support\Money::format($sale->total - ($sale->returns_sum_amount ?? 0)) }}</p></div>@empty<p class="p-8 text-gray-500">Покупок пока нет.</p>@endforelse
</div><div class="mt-6">{{ $sales->links() }}</div><p class="text-xs text-gray-500 mt-6">Выручка, прибыль, LTV и средний чек учитывают возвраты. Количество покупок — число исходных продаж. Источники сохраняются только при явном указании продавцом.</p>
@endsection
