@extends('layouts.app')
@section('title','Источники маркетинга — MVPs Retail')
@section('content')
@include('marketing.nav')
<h1 class="text-3xl font-semibold mb-7">{{ $kind==='channels' ? 'Каналы' : 'Кампании' }}</h1>
@if($kind==='channels' && !auth()->user()->company->is_demo)
<form method="POST" action="{{ route('marketing.defaults') }}" class="mb-5">@csrf<button class="border bg-white rounded-xl px-5 py-3">Добавить стандартные каналы</button></form>
@endif
<div class="bg-white border rounded-2xl overflow-x-auto mb-7"><table class="w-full text-sm text-left"><thead class="text-xs text-gray-500"><tr><th class="p-4">Название / ID</th><th class="p-4">Статус</th><th class="p-4">Настройки</th><th class="p-4">Действие</th></tr></thead><tbody class="divide-y">
@forelse($rows as $row)
<tr><td class="p-4 min-w-48">{{ $row->name }} · #{{ $row->id }}</td><td class="p-4">{{ $row->status==='active' ? 'Активна' : 'Архив' }}</td><td class="p-4 min-w-48">
@if($kind==='campaigns')
{{ $row->channel->name }}<p class="text-xs text-gray-500 mt-2">{{ $row->start_date }} — {{ $row->end_date ?? 'без окончания' }}</p><p class="text-xs text-gray-500 mt-2">{{ $row->utm_campaign ?? 'Нет UTM' }} · {{ $row->promo_code ?? 'Нет промокода' }}</p>
@else
Канал продаж и расходов
@endif
</td><td class="p-4"><a class="text-green-800 underline" href="{{ route('marketing.edit',['kind'=>$kind,'record'=>$row->id]) }}">Настройки</a></td></tr>
@empty
<tr><td colspan="4" class="p-8 text-gray-500">Пока нет записей.</td></tr>
@endforelse
</tbody></table></div><div class="mb-7">{{ $rows->links() }}</div>
<h2 class="text-xl font-semibold mb-4">Добавить {{ $kind==='channels' ? 'канал' : 'кампанию' }}</h2>
@include('marketing.form')
@endsection
