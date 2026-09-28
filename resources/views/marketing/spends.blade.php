@extends('layouts.app')
@section('title','Расходы на маркетинг — MVPs Retail')
@section('content')
@include('marketing.nav')
<h1 class="text-3xl font-semibold mb-3">Расходы на маркетинг</h1><p class="text-sm text-gray-500 mb-7">Журнал фактически внесённых расходов. Расход канала без кампании входит в итог канала и компании.</p>
@if(!auth()->user()->company->is_demo)
<form method="POST" action="{{ route('marketing.spend.store') }}" class="bg-white border rounded-2xl p-5 grid sm:grid-cols-2 gap-4 mb-7">@csrf
<input type="hidden" name="request_key" value="{{ $requestKey }}">
<div><label for="channel_id" class="block text-sm mb-2">Канал</label><select id="channel_id" name="channel_id" required class="border rounded-xl p-3 w-full"><option value="">Выберите</option>
@foreach($channels as $channel)
<option value="{{ $channel->id }}" @selected(App\Support\FormInput::old('channel_id') == $channel->id)>{{ $channel->name }} (#{{ $channel->id }})</option>
@endforeach
</select></div>
<div><label for="campaign_id" class="block text-sm mb-2">Кампания</label><select id="campaign_id" name="campaign_id" class="border rounded-xl p-3 w-full"><option value="">Без кампании</option>
@foreach($campaigns as $campaign)
<option value="{{ $campaign->id }}" @selected(App\Support\FormInput::old('campaign_id') == $campaign->id)>{{ $campaign->name }} (#{{ $campaign->id }})</option>
@endforeach
</select></div>
<div><label for="spent_on" class="block text-sm mb-2">Дата расхода</label><input id="spent_on" name="spent_on" type="date" value="{{ App\Support\FormInput::old('spent_on',now(auth()->user()->company->timezone)->toDateString()) }}" required class="border rounded-xl p-3 w-full"></div>
<div><label for="amount" class="block text-sm mb-2">Сумма, ₸</label><input id="amount" name="amount" inputmode="decimal" required value="{{ App\Support\FormInput::old('amount') }}" class="border rounded-xl p-3 w-full"></div>
<div class="sm:col-span-2"><label for="note" class="block text-sm mb-2">Комментарий</label><input id="note" name="note" maxlength="500" value="{{ App\Support\FormInput::old('note') }}" class="border rounded-xl p-3 w-full"></div><button class="rounded-xl bg-[#225b42] text-white px-5 py-3">Добавить расход</button>
</form>
<p class="mb-4"><a class="ui-button secondary" href="{{ route('transfer.index', ['kind'=>'marketing_spend']) }}">Мастер импорта CSV / XLSX с предпросмотром →</a></p>
<details class="bg-white border rounded-2xl p-5 mb-7"><summary class="cursor-pointer font-semibold">Импорт CSV</summary><p class="text-sm text-gray-500 my-4">UTF-8, запятая, до 1000 строк и 1 МБ. Заголовок: spent_on,channel_id,campaign_id,amount,note. Дата YYYY-MM-DD, сумма в тенге, campaign_id можно оставить пустым. ID видны в списках каналов и кампаний. Весь файл проверяется до завершения загрузки; повтор того же файла не создаёт дубликаты.</p>
<form method="POST" action="{{ route('marketing.spend.import') }}" enctype="multipart/form-data" class="flex flex-wrap gap-4">@csrf<input type="file" name="file" required accept=".csv,text/csv" aria-label="CSV расходов" class="max-w-full"><button class="rounded-xl bg-[#225b42] text-white px-5 py-3">Импортировать</button></form></details>
@endif
<div class="bg-white border rounded-2xl overflow-x-auto"><table class="w-full text-sm text-left"><thead class="text-xs text-gray-500"><tr><th class="p-4">Дата</th><th class="p-4">Канал / кампания</th><th class="p-4">Сумма</th><th class="p-4">Комментарий</th></tr></thead><tbody class="divide-y">
@forelse($rows as $row)
<tr><td class="p-4 whitespace-nowrap">{{ $row->spent_on }}</td><td class="p-4 min-w-48">{{ $row->channel->name }}<p class="text-xs text-gray-500 mt-2">{{ $row->campaign?->name ?? 'Без кампании' }}</p></td><td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($row->amount) }}</td><td class="p-4 min-w-48">{{ $row->note }}</td></tr>
@empty
<tr><td colspan="4" class="p-8 text-gray-500">Расходы ещё не внесены.</td></tr>
@endforelse
</tbody></table></div><div class="mt-5">{{ $rows->links() }}</div>
@endsection
