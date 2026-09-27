@extends('layouts.app')
@section('content')
@include('inventory.nav')
<div class="flex flex-wrap gap-2 mb-7">@foreach(App\Enums\InventoryDocumentType::cases() as $choice)<a class="text-sm px-3 py-2 rounded-full border {{ $choice === $type ? 'bg-[#225b42] text-white' : 'bg-white' }}" href="{{ route('stock-documents.create',['type'=>$choice->value]) }}">{{ $choice->label() }}</a>
@endforeach
</div><h1 class="text-3xl font-semibold mb-7">{{ $type->label() }}</h1>
@if($locations->isEmpty())<p class="bg-amber-50 text-amber-800 rounded-xl p-4 mb-5">Добавьте активный магазин или склад перед созданием документа.</p>
@endif
<form method="POST" action="{{ route('stock-documents.store') }}" x-data="inventoryDocumentForm(@js($initialItems), @js($variantOptions), @js(route('inventory.lookup')), @js($type->value))" class="min-w-0 space-y-6">@csrf<input type="hidden" name="type" value="{{ $type->value }}">
<section class="bg-white border rounded-2xl p-6 grid sm:grid-cols-2 gap-5"><div><label for="source_location_id">{{ $type === App\Enums\InventoryDocumentType::Transfer ? 'Откуда' : 'Место хранения' }}</label><select id="source_location_id" name="source_location_id" required class="w-full border rounded-xl p-3"><option value="">Выберите</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected(old('source_location_id') == $location->id)>{{ $location->name }}</option>
@endforeach
</select></div>
@if($type === App\Enums\InventoryDocumentType::Transfer)<div><label for="destination_location_id">Куда</label><select id="destination_location_id" name="destination_location_id" required class="w-full border rounded-xl p-3"><option value="">Выберите</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected(old('destination_location_id') == $location->id)>{{ $location->name }}</option>
@endforeach
</select></div>
@endif
<div><label for="document_date">Дата документа</label><input id="document_date" name="document_date" type="date" value="{{ old('document_date',now(auth()->user()->company->timezone)->format('Y-m-d')) }}" required></div>
@if($type === App\Enums\InventoryDocumentType::Receipt)<div><label for="supplier">Поставщик</label><input id="supplier" name="supplier" maxlength="160" value="{{ old('supplier') }}"></div>
@endif
@if($type === App\Enums\InventoryDocumentType::WriteOff)<div><label for="reason">Причина</label><select id="reason" name="reason" required class="w-full border rounded-xl p-3">@foreach(['damaged'=>'Повреждение','lost'=>'Утеря','expired'=>'Истёк срок','defect'=>'Брак','other'=>'Другое'] as $key=>$label)<option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>
@endforeach
</select></div>
@endif
<div class="sm:col-span-2"><label for="note">Комментарий</label><textarea class="w-full border rounded-xl p-3" id="note" name="note" maxlength="2000">{{ old('note') }}</textarea></div></section>
<section class="bg-white border rounded-2xl p-6"><h2 class="font-semibold text-xl">Товары</h2><div class="flex flex-wrap gap-3 mt-5"><div class="flex-1 min-w-0"><label for="scan">Добавить по штрихкоду или SKU</label><input id="scan" x-model="barcode" @keydown.enter.prevent="scan()" autocomplete="off" maxlength="120" placeholder="Сканируйте код и нажмите Enter"></div><button type="button" @click="scan()" :disabled="busy" class="border rounded-xl px-4 py-3 self-end">Добавить</button></div><p x-text="message" role="status" class="text-sm text-amber-700 mt-3"></p><p class="text-xs text-gray-500 mt-3">В списке — первые 50 SKU. Для остальных используйте точный штрихкод или SKU.</p>
<template x-for="(item,index) in items" :key="item.key"><div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mt-6 pt-5 border-t min-w-0"><div class="sm:col-span-2"><label :for="'variant-'+index">Товар / вариант</label><select :id="'variant-'+index" :name="'items['+index+'][product_variant_id]'" x-model="item.product_variant_id" @change="choose(item)" required class="w-full border rounded-xl p-3 min-w-0"><option value="">Выберите вариант</option><template x-for="variant in variants" :key="variant.id"><option :value="variant.id" x-text="variant.label"></option></template></select></div><div><label :for="'quantity-'+index">{{ $type === App\Enums\InventoryDocumentType::Count ? 'Фактически, шт.' : ($type === App\Enums\InventoryDocumentType::Adjustment ? 'Изменение, ± шт.' : 'Количество, шт.') }}</label><input :id="'quantity-'+index" :name="'items['+index+'][quantity]'" type="number" x-model="item.quantity" required min="{{ $type === App\Enums\InventoryDocumentType::Adjustment ? -1000000 : ($type === App\Enums\InventoryDocumentType::Count ? 0 : 1) }}" max="1000000"></div>
@if($type === App\Enums\InventoryDocumentType::Receipt)<div><label :for="'cost-'+index">Цена закупки, ₸</label><input :id="'cost-'+index" :name="'items['+index+'][purchase_price]'" x-model="item.purchase_price" inputmode="decimal" required></div>
@endif
<button type="button" @click="remove(index)" class="text-sm text-gray-500 underline text-left">Убрать позицию</button></div></template><button type="button" @click="add()" :disabled="items.length >= 100" class="border rounded-xl px-4 py-3 text-sm mt-6">+ Ещё позиция</button></section>
@if($type === App\Enums\InventoryDocumentType::Count)<p class="text-sm text-gray-500">Введите фактически посчитанное количество для выбранных SKU. Ожидаемый остаток сохранится при создании черновика. Если склад изменится до подтверждения, подсчёт придётся повторить.</p>
@endif
@if($type === App\Enums\InventoryDocumentType::Adjustment)<p class="text-sm text-gray-500">Положительное число добавляет товар, отрицательное — уменьшает остаток. Укажите причину в комментарии.</p>
@endif
<button class="bg-[#225b42] text-white rounded-xl px-5 py-3" @disabled($locations->isEmpty())>Создать черновик</button><p class="text-xs text-gray-500">Остатки изменятся только после подтверждения документа.</p></form>
@endsection
