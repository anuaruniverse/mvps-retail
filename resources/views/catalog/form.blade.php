@extends('layouts.app')
@section('content')
@include('catalog.nav')
<h1 class="text-3xl font-semibold mb-7">{{ $product->exists ? 'Редактировать товар' : 'Новый товар' }}</h1>
<form method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}" class="bg-white border rounded-2xl p-6 lg:p-8 max-w-4xl">@csrf
@if($product->exists) @method('PUT')
@endif
<div class="grid sm:grid-cols-2 gap-5">
@foreach(['name'=>'Название товара','sku_base'=>'Базовый SKU','season'=>'Сезон','collection'=>'Коллекция','supplier'=>'Поставщик'] as $key=>$label)
<div><label for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $product->$key) }}" @required(in_array($key, ['name','sku_base'])) maxlength="{{ ['name'=>160,'sku_base'=>64,'season'=>80,'collection'=>120,'supplier'=>160][$key] }}"></div>
@endforeach
<div><label for="status">Статус</label><select id="status" name="status" class="w-full rounded-xl border p-3">@foreach(['active'=>'Активный','draft'=>'Черновик','archived'=>'Архив'] as $key=>$label)<option value="{{ $key }}" @selected(old('status', $product->status ?? 'active') === $key)>{{ $label }}</option>
@endforeach
</select></div>
@foreach(['category_id'=>['Категория',$categories], 'brand_id'=>['Бренд',$brands]] as $key=>[$label,$items])<div><label for="{{ $key }}">{{ $label }}</label><select id="{{ $key }}" name="{{ $key }}" class="w-full rounded-xl border p-3"><option value="">Не указан</option>@foreach($items as $item)<option value="{{ $item->id }}" @selected(old($key, $product->$key) == $item->id)>{{ $item->name }}{{ $item->status === 'archived' ? ' (архив)' : '' }}</option>
@endforeach
</select></div>
@endforeach
</div><div class="mt-5"><label for="description">Описание</label><textarea id="description" name="description" maxlength="5000" rows="4" class="w-full border rounded-xl p-3">{{ old('description', $product->description) }}</textarea></div><p class="text-xs text-gray-500 mt-3">SKU: латинские буквы, цифры, точки, дефисы и подчёркивания.</p><div class="flex gap-4 items-center mt-7"><button class="rounded-xl bg-[#225b42] text-white px-5 py-3">Сохранить товар</button><a class="text-sm text-gray-500" href="{{ $product->exists ? route('products.show', $product) : route('products.index') }}">Отмена</a></div></form>
@endsection
