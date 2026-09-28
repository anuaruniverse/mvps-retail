@extends('layouts.app')
@section('content')
@if($sale->is_historical_import)<div class="ui-notice">Историческая продажа из импорта. Учтена в аналитике без списания текущего остатка; себестоимость взята из файла. Возврат сегодня добавит товар на склад.</div>@endif
@if($sale->attribution)
<p class="bg-white border rounded-xl p-4 mb-5 text-sm">Атрибуция: {{ $sale->attribution->channel_name ?? 'Источник неизвестен' }} · {{ $sale->attribution->campaign_name ?? 'Без кампании' }} · {{ ['promo'=>'Промокод','utm'=>'UTM','manual_campaign'=>'Кампания продавца','manual_channel'=>'Канал продавца','confirmed_history'=>'Подтверждённая история','unknown'=>'Не определена'][$sale->attribution->method] }}</p>
@endif
@include('sales.nav')
<div class="flex flex-wrap justify-between gap-4 mb-7"><div><h1 class="text-3xl font-semibold">Продажа #{{ $sale->id }}</h1><p class="text-sm text-gray-500 mt-3">{{ $sale->store->name }} · {{ $sale->salesperson->name }} · {{ $sale->sold_at->timezone(auth()->user()->company->timezone)->format('d.m.Y H:i') }}</p></div>@can('create',App\Models\SaleReturn::class)<a class="self-start border bg-white rounded-xl px-5 py-3 text-sm" href="{{ route('sales.returns.create',$sale) }}">Оформить возврат</a>@endcan
</div>
@php($refund = $sale->returns->sum('amount'))
@php($reversedProfit = $sale->returns->sum('gross_profit'))
<div class="grid sm:grid-cols-3 gap-4 mb-6">@foreach(['Выручка после возвратов'=>$sale->total-$refund,'Себестоимость после возвратов'=>$sale->cogs-$sale->returns->sum('cogs'),'Валовая прибыль после возвратов'=>$sale->gross_profit-$reversedProfit] as $label=>$amount)<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">{{ $label }}</p><p class="text-2xl font-semibold">{{ App\Support\Money::format($amount) }}</p></div>@endforeach
</div>
<div class="bg-white border rounded-2xl overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="p-4">Товар / SKU</th><th class="p-4">Количество</th><th class="p-4">Цена</th><th class="p-4">Скидка</th><th class="p-4">Сумма</th></tr></thead><tbody class="divide-y">@foreach($sale->items as $item)<tr><td class="p-4 min-w-48">{{ $item->product_name }}<p class="text-xs text-gray-500 mt-1">{{ $item->sku }} · {{ $item->size }} / {{ $item->color }}</p></td><td class="p-4">{{ $item->quantity }}@if($item->returnItems->sum('quantity'))<p class="text-xs text-gray-500">Возвращено: {{ $item->returnItems->sum('quantity') }}</p>@endif
</td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($item->unit_price) }}</td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($item->discount) }}</td><td class="p-4 whitespace-nowrap font-semibold">{{ App\Support\Money::format($item->total) }}</td></tr>@endforeach
</tbody></table></div>
<div class="bg-white border rounded-2xl p-5 mt-6 grid sm:grid-cols-2 gap-4 text-sm"><p>Покупатель: {{ $sale->customer?->name ?? 'Без покупателя' }}</p><p>Оплата: {{ ['cash'=>'Наличные','card'=>'Карта','kaspi'=>'Kaspi','bank_transfer'=>'Банковский перевод'][$sale->payment_method] }}</p><p>Источник: {{ $sale->marketing_source ?? 'Не указан' }}</p><p>Кампания: {{ $sale->campaign_label ?? 'Не указана' }}</p><p>Промокод: {{ $sale->promo_code ?? 'Нет' }}</p><p>Скидка на чек: {{ App\Support\Money::format($sale->discount) }}</p></div>
@if($sale->returns->isNotEmpty())<h2 class="text-xl font-semibold mt-8 mb-4">Возвраты</h2><div class="bg-white border rounded-2xl divide-y">@foreach($sale->returns as $return)<div class="p-5"><p class="font-semibold">Возврат #{{ $return->id }} · {{ App\Support\Money::format($return->amount) }}</p><p class="text-sm text-gray-500 mt-2">{{ ['wrong_size'=>'Не подошёл размер','customer_changed_mind'=>'Покупатель передумал','defect'=>'Брак','exchange'=>'Обмен','other'=>'Другое'][$return->reason] }} · {{ $return->returned_at->timezone(auth()->user()->company->timezone)->format('d.m.Y H:i') }}</p>@foreach($return->items as $item)<p class="text-sm mt-2">{{ $item->saleItem->sku }} × {{ $item->quantity }}</p>@endforeach
@if($return->note)<p class="text-sm mt-2">{{ $return->note }}</p>@endif
</div>@endforeach
</div>@endif

<p class="text-xs text-gray-500 mt-6">Продажа и возвраты сохраняются в истории. Это управленческий документ, не фискальный чек. Указанный источник — ручная отметка продавца.</p>
@endsection
