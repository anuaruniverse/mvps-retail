<form method="POST" action="{{ $record ? route('marketing.update',['kind'=>$kind,'record'=>$record->id]) : route('marketing.store',['kind'=>$kind]) }}" class="bg-white border rounded-2xl p-5 space-y-4 max-w-2xl">
@csrf
@if($record)
@method('PATCH')
@endif
<div><label for="name" class="block text-sm mb-2">Название</label><input id="name" name="name" required maxlength="{{ $kind==='channels' ? 120 : 160 }}" value="{{ App\Support\FormInput::old('name',$record?->name) }}" class="border rounded-xl p-3 w-full"></div>
<div><label for="status" class="block text-sm mb-2">Статус</label><select id="status" name="status" class="border rounded-xl p-3 w-full">
@foreach(['active'=>'Активна','archived'=>'Архив'] as $value=>$label)
<option value="{{ $value }}" @selected(App\Support\FormInput::old('status',$record?->status ?? 'active') === $value)>{{ $label }}</option>
@endforeach
</select></div>
@if($kind==='campaigns')
<div><label for="channel_id" class="block text-sm mb-2">Канал</label><select id="channel_id" name="channel_id" required class="border rounded-xl p-3 w-full"><option value="">Выберите канал</option>
@foreach($channels as $channel)
<option value="{{ $channel->id }}" @selected(App\Support\FormInput::old('channel_id',$record?->channel_id) == $channel->id)>{{ $channel->name }} (#{{ $channel->id }})</option>
@endforeach
</select></div>
@foreach(['start_date'=>'Начало','end_date'=>'Окончание'] as $field=>$label)
<div><label for="{{ $field }}" class="block text-sm mb-2">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="date" value="{{ App\Support\FormInput::old($field,$record?->$field) }}" @required($field==='start_date') class="border rounded-xl p-3 w-full"></div>
@endforeach
@foreach(['utm_source','utm_medium','utm_campaign','promo_code'] as $field)
<div><label for="{{ $field }}" class="block text-sm mb-2">{{ $field==='promo_code' ? 'Промокод' : $field }}</label><input id="{{ $field }}" name="{{ $field }}" maxlength="{{ $field==='promo_code'?80:160 }}" value="{{ App\Support\FormInput::old($field,$record?->$field) }}" class="border rounded-xl p-3 w-full"></div>
@endforeach
<p class="text-xs text-gray-500">UTM нормируются в нижний регистр, промокод — в верхний. Код связан с кампанией и не применяет скидку автоматически. Для изменения канала существующей кампании создайте новую кампанию.</p>
@endif
@if(!auth()->user()->company->is_demo)
<button class="bg-[#225b42] rounded-xl text-white px-5 py-3">Сохранить</button>
@endif
</form>
