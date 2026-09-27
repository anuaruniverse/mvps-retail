@extends('layouts.app')
@section('content')
@include('inventory.nav')
<h1 class="text-3xl font-semibold mb-7">{{ $location->exists ? 'Редактировать место хранения' : 'Новый магазин или склад' }}</h1>
@php($entity = $location->store ?? $location->warehouse)
<form x-data="{ kind: @js(old('kind',$location->kind ?? 'store')) }" method="POST" action="{{ $location->exists ? route('locations.update',$location) : route('locations.store') }}" class="max-w-3xl border bg-white rounded-2xl p-6 lg:p-8 space-y-5">@csrf
@if($location->exists) @method('PUT')<input type="hidden" name="kind" value="{{ $location->kind }}"><p class="text-sm text-gray-500">{{ $location->kind === 'store' ? 'Магазин' : 'Склад' }}</p>
@else
<div><label for="kind">Тип</label><select id="kind" name="kind" x-model="kind" class="w-full border rounded-xl p-3"><option value="store">Магазин</option><option value="warehouse">Склад</option></select></div>
@endif
<div><label for="name">Название</label><input id="name" name="name" maxlength="120" required value="{{ old('name',$location->name) }}"></div><div><label for="address">Адрес</label><input id="address" name="address" maxlength="255" value="{{ old('address',$entity?->address) }}"></div><div x-show="kind === 'store'" class="grid sm:grid-cols-2 gap-5"><div><label for="phone">Телефон</label><input id="phone" name="phone" maxlength="30" value="{{ old('phone',$entity?->phone) }}"></div><div><label for="manager_id">Управляющий</label><select id="manager_id" name="manager_id" class="w-full border rounded-xl p-3"><option value="">Не назначен</option>@foreach($managers as $manager)<option value="{{ $manager->id }}" @selected(old('manager_id',$entity?->manager_id) == $manager->id)>{{ $manager->name }}</option>
@endforeach
</select></div></div><div><label for="status">Статус</label><select id="status" name="status" class="w-full border rounded-xl p-3"><option value="active" @selected(old('status',$location->status) !== 'inactive')>Активный</option><option value="inactive" @selected(old('status',$location->status) === 'inactive')>Неактивный</option></select></div><p class="text-xs text-gray-500">Неактивное место хранения сохраняет историю и остатки, но новые операции недоступны.</p><button class="bg-[#225b42] text-white rounded-xl px-5 py-3">Сохранить</button></form>
@endsection
