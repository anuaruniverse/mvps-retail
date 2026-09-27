@extends('layouts.app')
@section('content')
<h1 class="text-3xl font-semibold mb-7">{{ $customer->exists ? 'Редактировать клиента' : 'Новый клиент' }}</h1>
@if($errors->any())<div class="bg-red-50 text-red-800 rounded-xl p-4 mb-6"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
</ul></div>@endif

<form method="POST" action="{{ $customer->exists ? route('customers.update',$customer) : route('customers.store') }}" class="bg-white border rounded-2xl p-6 space-y-5 max-w-2xl">@csrf @if($customer->exists)@method('PATCH')@endif

@foreach(['name'=>'Имя','phone'=>'Телефон','email'=>'Email'] as $field=>$label)<div><label for="{{ $field }}" class="block text-sm mb-2">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}" value="{{ App\Support\FormInput::old($field,$customer->$field) }}" maxlength="{{ $field === 'name' ? 120 : ($field === 'phone' ? 30 : 255) }}" @required($field === 'name') class="w-full border rounded-xl p-3"></div>@endforeach

<div class="grid sm:grid-cols-2 gap-4"><div><label for="birthday" class="block text-sm mb-2">Дата рождения</label><input id="birthday" name="birthday" type="date" value="{{ App\Support\FormInput::old('birthday',$customer->birthday?->format('Y-m-d')) }}" class="w-full border rounded-xl p-3"></div><div><label for="gender" class="block text-sm mb-2">Пол (необязательно)</label><select id="gender" name="gender" class="w-full border rounded-xl p-3"><option value="">Не указан</option>@foreach(['female'=>'Женский','male'=>'Мужской','unspecified'=>'Не уточнять'] as $key=>$label)<option value="{{ $key }}" @selected(App\Support\FormInput::old('gender',$customer->gender) === $key)>{{ $label }}</option>@endforeach
</select></div></div>
<div><label for="status" class="block text-sm mb-2">Статус</label><select id="status" name="status" class="w-full border rounded-xl p-3"><option value="active" @selected(App\Support\FormInput::old('status',$customer->status) === 'active')>Активный</option><option value="archived" @selected(App\Support\FormInput::old('status',$customer->status) === 'archived')>Архив</option></select></div><div class="flex flex-wrap gap-4 items-center"><button class="bg-[#225b42] text-white rounded-xl px-5 py-3">Сохранить клиента</button><a class="text-sm text-gray-500 underline" href="{{ route('customers.index') }}">Назад к клиентам</a></div></form>
@endsection
