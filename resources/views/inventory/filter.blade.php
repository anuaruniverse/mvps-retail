<form class="grid sm:grid-cols-3 gap-3 mb-6"><div><label for="location">Место хранения</label><select id="location" name="location" class="w-full rounded-xl border bg-white p-3"><option value="">Все места хранения</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected(($filters['location'] ?? '') == $location->id)>{{ $location->name }}{{ $location->status === 'inactive' ? ' (неактивно)' : '' }}</option>
@endforeach
</select></div><div><label for="q">Поиск по SKU / штрихкоду</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Введите название или код"></div><div class="flex gap-4 items-end"><button class="rounded-xl border bg-white px-5 py-3 text-sm">Показать</button>@if(request()->routeIs('inventory.index'))<label class="text-xs flex gap-2 items-center pb-3"><input class="w-auto" type="checkbox" name="low" value="1" @checked($filters['low'] ?? false)>Мало товара</label>
@endif
</div></form>
