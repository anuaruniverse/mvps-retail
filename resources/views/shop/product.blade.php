@extends('layouts.shop')
@section('content')
<a class="text-sm text-green-800" href="{{ route('shop.index',$shop->slug) }}">← В каталог</a>
<div class="grid md:grid-cols-2 gap-8 mt-6"><div class="space-y-3">@forelse($product->images as $image)<img class="w-full rounded-2xl bg-white object-contain max-h-[600px]" src="{{ route('shop.image',[$shop->slug,$image->id]) }}" alt="{{ $product->name }}">@empty<div class="aspect-square rounded-2xl bg-[#e8ede9] flex items-center justify-center text-gray-500">Фотография появится позже</div>@endforelse</div>
<div><h1 class="text-3xl font-semibold break-words">{{ $product->name }}</h1><p class="mt-4 text-gray-600 whitespace-pre-line">{{ $product->description }}</p>
<form x-data="shopVariants({{ \Illuminate\Support\Js::from($choices) }})" class="mt-8 bg-white border rounded-2xl p-6 space-y-5" method="POST" action="{{ route('shop.cart.add',$shop->slug) }}">@csrf
<div x-show="false"><label for="variant_id">Размер и цвет</label><select id="variant_id" name="variant_id" :disabled="true" class="border rounded-xl p-3 w-full" required>@foreach($variants as $variant)<option value="{{ $variant->id }}" @disabled($variant->available<1)>{{ $variant->size }} / {{ $variant->color }} — {{ \App\Support\Money::format($variant->selling_price) }} · {{ max(0,(int)$variant->available) }} шт.</option>@endforeach</select></div>
<div x-cloak class="space-y-5"><div><label for="size">Размер</label><select class="border rounded-xl p-3 w-full" id="size" x-model="size" @change="chooseSize()"><template x-for="value in sizes" :key="value"><option :value="value" x-text="value"></option></template></select></div>
<div><label for="color">Цвет</label><select class="border rounded-xl p-3 w-full" id="color" x-model="color"><template x-for="value in colors" :key="value"><option :value="value" x-text="value"></option></template></select></div>
<p class="text-xl" x-text="selected?.price ?? 'Выберите вариант'"></p><p class="text-sm text-gray-500" aria-live="polite" x-text="selected?.available ? 'В наличии: ' + selected.available + ' шт.' : 'Нет в наличии'"></p></div>
<input type="hidden" name="variant_id" disabled :disabled="!selected" :value="selected?.id ?? ''">
<div><label for="quantity">Количество</label><input type="number" id="quantity" name="quantity" min="1" max="100" :max="Math.min(100, selected?.available || 1)" value="1" required></div>
<button class="w-full bg-[#358260] text-white rounded-xl p-3 disabled:opacity-40" :disabled="!selected || selected.available < 1" @disabled($variants->every(fn($v)=>$v->available<1))>Добавить в корзину</button><p class="text-xs text-gray-500">Резерв на {{ $shop->reservation_hours }} ч. после оформления. Оплата при получении.</p></form></div></div>
@endsection
