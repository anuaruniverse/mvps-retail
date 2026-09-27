@extends('layouts.app')
@section('title','Маркетинг — MVPs Retail')
@section('content')
@include('marketing.nav')
@if($hasSampleData)
<p class="bg-amber-50 text-amber-800 border rounded-xl p-4 mb-5 text-sm">В показателях этой компании есть вымышленные операции. Кампании и покупатели с отметкой [ТЕСТ] добавлены для проверки интерфейса.</p>
@endif
<h1 class="text-3xl font-semibold mb-3">Маркетинг: результат после расходов</h1>
<p class="text-sm text-gray-500 mb-7">Подтверждённые источники отдельно от неизвестных. Возвраты учитываются по дате оформления.</p>
<form method="GET" class="flex flex-wrap gap-4 bg-white border rounded-2xl p-5 mb-7">
<div><label for="from" class="block text-xs mb-2">С даты</label><input id="from" name="from" type="date" required value="{{ $period->from }}" class="border rounded-xl p-3"></div>
<div><label for="to" class="block text-xs mb-2">По дату включительно</label><input id="to" name="to" type="date" required value="{{ $period->to }}" class="border rounded-xl p-3"></div><button class="bg-[#225b42] text-white rounded-xl px-5 py-3 self-end">Показать</button>
</form>
@include('marketing.kpis',['marketing'=>$summary])
<h2 class="text-xl font-semibold mb-4">Кампании</h2>
@include('marketing.table',['rows'=>$campaigns,'kind'=>'campaigns'])
<div class="mt-5 mb-7">{{ $campaigns->links() }}</div>
<h2 class="text-xl font-semibold mb-4">Каналы</h2>
@include('marketing.table',['rows'=>$channels,'kind'=>'channels'])
<p class="text-xs text-gray-500 mt-6">ROAS = net атрибутированная выручка / расходы. CAC = расходы / новые известные покупатели, чья первая покупка в компании относится к этому источнику. При нулевой базе — «—». LTV — средняя net выручка за всё время до текущего момента по покупателям источника в периоде; она не суммируется между кампаниями. Даты расходов и операций: {{ $period->timezone }}. Каналы: первые 100 по выручке.</p>
@if(!auth()->user()->company->is_demo)
<details class="bg-white border rounded-2xl p-5 mt-7"><summary class="cursor-pointer font-semibold">Подтвердить источник старой продажи</summary><p class="text-sm text-gray-500 my-4">Для продажи, оформленной до подключения атрибуции. Укажите кампанию только при наличии подтверждения. Уже зафиксированный источник не перезаписывается.</p><form method="POST" action="{{ route('marketing.attribution.store') }}" class="flex flex-wrap gap-4">@csrf
<div><label for="sale_id" class="block text-sm mb-2">Номер продажи</label><input id="sale_id" name="sale_id" type="number" min="1" required class="border rounded-xl p-3"></div>
<div><label for="campaign_id" class="block text-sm mb-2">ID кампании</label><input id="campaign_id" name="campaign_id" type="number" min="1" required class="border rounded-xl p-3"></div>
<button class="bg-[#225b42] text-white rounded-xl px-5 py-3 self-end">Подтвердить источник</button></form></details>
@endif
@endsection
