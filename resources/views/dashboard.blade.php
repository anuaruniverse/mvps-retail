@extends('layouts.app')
@section('title','Обзор бизнеса — MVPs Retail')
@section('content')
<div class="page-heading"><div><p class="eyebrow">Пульс вашего бизнеса</p><h1>Обзор бизнеса</h1><p>{{ $company->name }} · Главное, чтобы видеть полную картину.</p></div><div class="page-heading-actions"><a class="ui-button secondary" href="{{ route('recommendations.index') }}"><x-icon name="spark"/> Рекомендации</a>@if(auth()->user()->hasPermission('manage_sales'))<a class="ui-button" href="{{ route('pos') }}"><x-icon name="bag"/> Новая продажа</a>@endif</div></div>
@include('analytics.nav')
@include('analytics.filter')
@include('analytics.kpis')
@if(!$summary['transactions'] && !$summary['units_returned'])
<p class="bg-green-50 text-green-800 p-5 rounded-xl mb-7">За выбранный период нет продаж и возвратов. Складские показатели рассчитаны по текущим остаткам.</p>
@endif
<div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-7">
@foreach(['Новых покупателей'=>$customers['new'],'Повторных покупателей'=>$customers['repeat'],'Низкие остатки'=>$lowCount,'Залежавшиеся позиции'=>$deadCount] as $label=>$number)
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">{{ $label }}</p><p class="text-2xl font-semibold">{{ $number }}</p></div>
@endforeach
</div>
<div class="bg-white border rounded-2xl p-5 mb-7"><p class="text-sm">Выручка относительно предыдущих {{ $period->days }} дней: <strong>{{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::change($summary['revenue'],$previous['revenue']),'%') }}</strong></p><p class="text-xs text-gray-500 mt-2">Предыдущий период {{ $period->previous()->from }} — {{ $period->previous()->to }}: {{ App\Support\Money::format($previous['revenue']) }}. Процент не рассчитывается при нулевой или отрицательной базе.</p></div>
@include('analytics.chart')
<div class="insight-callout"><x-icon name="spark"/><div><h2>Остатки подсказывают следующий шаг</h2><p>Проверьте, что пополнить, куда переместить товар и какие позиции пора пересмотреть.</p></div><a class="ui-button secondary" href="{{ route('recommendations.index') }}">К рекомендациям <x-icon name="arrow"/></a></div>
<div class="bg-white border rounded-2xl p-5 mb-7"><h2 class="text-xl font-semibold mb-4">Сравнения выручки</h2><div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead class="text-xs text-gray-500"><tr><th class="p-3">Периоды</th><th class="p-3">Сейчас</th><th class="p-3">Ранее</th><th class="p-3">Изменение</th></tr></thead><tbody>@foreach($comparisons as $comparison)<tr class="border-t"><td class="p-3 min-w-64">{{ $comparison['label'] }}<p class="text-xs text-gray-400 mt-1">{{ $comparison['dates'] }}</p></td><td class="p-3 whitespace-nowrap">{{ App\Support\Money::format($comparison['current']['revenue']) }}</td><td class="p-3 whitespace-nowrap">{{ App\Support\Money::format($comparison['previous']['revenue']) }}</td><td class="p-3">{{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::change($comparison['current']['revenue'],$comparison['previous']['revenue']),'%') }}</td></tr>@endforeach
</tbody></table></div></div>
<div class="grid lg:grid-cols-2 gap-6 mb-7"><section class="bg-white border rounded-2xl p-5"><div class="flex flex-wrap justify-between gap-3 mb-5"><h2 class="text-xl font-semibold">Мало товара</h2><a class="text-sm text-green-800 underline" href="{{ route('analytics.low',$period->query()) }}">Все позиции</a></div>@forelse($low as $row)<div class="border-t py-4"><p class="font-semibold text-sm">{{ $row->product_name }}</p><p class="text-xs text-gray-500 mt-1">{{ $row->sku }} · {{ $row->location_name }}</p><p class="text-sm mt-2">Доступно {{ $row->available }} · Порог {{ $row->reorder_point }}</p></div>@empty<p class="text-sm text-gray-500">Нет активных позиций ниже заданного порога.</p>@endforelse
</section><section class="bg-white border rounded-2xl p-5"><div class="flex flex-wrap justify-between gap-3 mb-5"><h2 class="text-xl font-semibold">Залежавшийся товар</h2><a class="text-sm text-green-800 underline" href="{{ route('analytics.dead',$period->query()) }}">Все позиции</a></div>@forelse($dead as $row)<div class="border-t py-4"><p class="font-semibold text-sm">{{ $row->product_name }}</p><p class="text-xs text-gray-500 mt-1">{{ $row->sku }} · {{ $row->location_name }}</p><p class="text-sm mt-2">{{ $row->on_hand }} шт. · {{ App\Support\Money::format($row->stock_value) }}</p></div>@empty<p class="text-sm text-gray-500">Нет остатков без продаж от {{ $company->analytics_dead_days }} дней.</p>@endforelse
</section></div>
<section class="bg-white border rounded-2xl p-5 mb-7"><h2 class="text-xl font-semibold mb-4">Товары по валовой прибыли</h2>@include('analytics.top-products')</section>
<section class="mt-7"><h2 class="font-semibold text-xl mb-4">Маркетинг всей компании за выбранный период</h2>@include('marketing.kpis')</section>
<p class="text-xs text-gray-500">Количество низких и залежавшихся позиций считается по сочетанию SKU и места хранения. Новые/повторные покупатели — известные клиенты с покупкой в периоде; возврат не удаляет факт покупки.</p>
@endsection
