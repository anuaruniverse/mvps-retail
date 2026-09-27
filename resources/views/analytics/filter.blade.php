<form class="bg-white border rounded-2xl p-5 flex flex-wrap gap-4 items-end mb-7" method="GET">
<div><label for="from" class="block text-xs text-gray-500 mb-2">С даты</label><input id="from" type="date" name="from" value="{{ App\Support\FormInput::old('from',$period->from) }}" required class="border rounded-xl p-3"></div>
<div><label for="to" class="block text-xs text-gray-500 mb-2">По дату включительно</label><input id="to" type="date" name="to" value="{{ App\Support\FormInput::old('to',$period->to) }}" required class="border rounded-xl p-3"></div>
<div class="min-w-0"><label for="store" class="block text-xs text-gray-500 mb-2">Магазин</label><select id="store" name="store" class="border rounded-xl p-3 max-w-full">@unless(request()->routeIs('analytics.store'))<option value="">Вся компания</option>@endunless
@foreach($stores as $storeOption)<option value="{{ $storeOption->id }}" @selected($period->store === $storeOption->id)>{{ $storeOption->name }}</option>@endforeach

</select></div>
@if(in_array(request()->route()->getName(),['analytics.products','analytics.low','analytics.dead']))
<div class="min-w-0"><label for="q" class="block text-xs text-gray-500 mb-2">Товар / SKU</label><input id="q" name="q" maxlength="120" value="{{ App\Support\FormInput::old('q',request('q')) }}" class="border rounded-xl p-3 w-full min-w-0"></div>
@endif

@if(request()->routeIs('analytics.products'))
<div><label for="classification" class="block text-xs text-gray-500 mb-2">Скорость продаж</label><select id="classification" name="classification" class="border rounded-xl p-3"><option value="">Все товары</option>@foreach(['FAST'=>'Быстро','NORMAL'=>'Нормально','SLOW'=>'Медленно','DEAD'=>'Залежавшийся'] as $key=>$label)<option value="{{ $key }}" @selected(request('classification') === $key)>{{ $label }}</option>@endforeach

</select></div>
@endif

<button class="rounded-xl bg-[#225b42] px-5 py-3 text-sm text-white">Показать</button>
</form>
<p class="text-xs text-gray-500 mb-6">Даты: {{ $company->timezone }}. Выручка и прибыль учитывают возвраты по дате их оформления. Остатки — на {{ $period->asOf->timezone($company->timezone)->format('d.m.Y H:i') }}.</p>
