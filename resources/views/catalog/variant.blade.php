@extends('layouts.app')
@section('content')
@include('catalog.nav')
<p class="text-sm text-gray-500 mb-2">{{ $product->name }}</p><h1 class="text-3xl font-semibold mb-7">{{ $variant->exists ? 'Редактировать вариант' : 'Новый размер и цвет' }}</h1>
<form method="POST" action="{{ $variant->exists ? route('variants.update', [$product,$variant]) : route('variants.store', $product) }}" class="bg-white border rounded-2xl p-6 lg:p-8 max-w-3xl">@csrf
@if($variant->exists) @method('PATCH')
@endif
<div class="grid sm:grid-cols-2 gap-5">@foreach(['sku'=>'SKU варианта','barcode'=>'Штрихкод','size'=>'Размер','color'=>'Цвет'] as $key=>$label)<div><label for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $key === 'barcode' ? ($variant->barcode ?? request('barcode')) : $variant->$key) }}" maxlength="{{ $key === 'size' ? 32 : 64 }}" @required($key !== 'barcode')></div>
@endforeach
@foreach(['purchase_price'=>'Закупочная цена, ₸','selling_price'=>'Цена продажи, ₸','compare_price'=>'Цена до скидки, ₸'] as $key=>$label)<div><label for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" inputmode="decimal" value="{{ old($key, App\Support\Money::input($variant->$key)) }}" placeholder="0,00" @required($key !== 'compare_price')></div>
@endforeach
@foreach(['reorder_point'=>'Порог пополнения, шт.', 'safety_stock'=>'Страховой запас, шт.', 'lead_time_days'=>'Срок поставки, дней'] as $key=>$label)<div><label for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" type="number" min="0" max="{{ $key === 'lead_time_days' ? 365 : 1000000 }}" required value="{{ old($key, $variant->$key ?? ($key === 'lead_time_days' ? 7 : 0)) }}"></div>
@endforeach
<div><label for="status">Статус</label><select id="status" name="status" class="w-full border rounded-xl p-3"><option value="active" @selected(old('status', $variant->status) !== 'archived')>Активный</option><option value="archived" @selected(old('status', $variant->status) === 'archived')>Архив</option></select></div></div><p class="text-xs text-gray-500 mt-4">Цены в тенге, до двух знаков после запятой. SKU и штрихкод должны быть уникальны в вашей компании.</p><div class="mt-7 flex gap-4 items-center"><button class="bg-[#225b42] text-white rounded-xl px-5 py-3">Сохранить вариант</button><a class="text-sm text-gray-500" href="{{ route('products.show', $product) }}">Отмена</a></div></form>
@endsection
