@extends('layouts.app')
@section('title','Новая продажа — MVPs Retail')
@section('content')
@include('sales.nav')
<div class="mb-7"><p class="text-xs tracking-widest text-green-800 mb-2">КАЖДАЯ ПРОДАЖА НА СВОЁМ МЕСТЕ</p><h1 class="text-3xl font-semibold">Новая продажа</h1><p class="text-sm text-gray-500 mt-3">Сканируйте товар, выберите покупателя и оформите продажу.</p></div>
@if($locations->isEmpty())<p class="bg-amber-50 p-5 rounded-xl">Сначала создайте активный магазин в разделе «Склад» и проведите приёмку или перемещение товара.</p>@else

<form method="POST" action="{{ route('sales.store') }}" x-data="retailPos(@js($initialItems), @js($variants), @js(route('pos.lookup')), @js(route('pos.customers')), @js((string)App\Support\FormInput::old('inventory_location_id',$locations->first()->id)), @js((string)App\Support\FormInput::old('customer_id','')))" @submit="submitting = true">
@csrf<input type="hidden" name="request_key" value="{{ $requestKey }}">
<div class="grid xl:grid-cols-[minmax(0,1fr)_340px] gap-6">
<div class="min-w-0 space-y-6">
<div class="bg-white border rounded-2xl p-5 grid sm:grid-cols-2 gap-4">
<div><label class="block text-sm mb-2" for="inventory_location_id">Магазин</label><select class="w-full min-w-0 border rounded-xl p-3" id="inventory_location_id" name="inventory_location_id" x-model="location" @change="refresh()" required>@foreach($locations as $location)<option value="{{ $location->id }}">{{ $location->name }}</option>@endforeach
</select></div>
<div><label class="block text-sm mb-2" for="salesperson_id">Продавец</label><select class="w-full min-w-0 border rounded-xl p-3" id="salesperson_id" name="salesperson_id" required>@foreach($people as $person)<option value="{{ $person->id }}" @selected(App\Support\FormInput::old('salesperson_id',auth()->id()) == $person->id)>{{ $person->name }}</option>@endforeach
</select></div>
</div>
<div class="bg-white border rounded-2xl p-5">
<label class="block text-sm mb-2" for="pos_scan">Штрихкод или точный SKU</label><div class="flex gap-2"><input id="pos_scan" x-ref="scan" class="border rounded-xl p-3 w-full min-w-0" x-model="barcode" @keydown.enter.prevent="scan()" placeholder="Сканируйте и нажмите Enter" autocomplete="off"><button type="button" class="border rounded-xl px-4" @click="scan()" :disabled="busy">Добавить</button></div>
<label class="block text-sm mt-5 mb-2" for="product_search">Поиск товара</label><div class="flex gap-2"><input id="product_search" x-model="search" @keydown.enter.prevent="refresh()" class="border rounded-xl p-3 w-full min-w-0" placeholder="Название или SKU"><button type="button" class="border rounded-xl px-4" @click="refresh()" :disabled="busy">Найти</button></div>
<p class="text-xs text-gray-500 mt-3">До 30 результатов. Для остальных товаров используйте поиск или сканер.</p><p x-text="message" role="status" class="text-sm text-green-800 mt-3"></p>
</div>
<div class="bg-white border rounded-2xl p-5"><h2 class="font-semibold text-lg mb-5">Корзина</h2>
<template x-for="(item,index) in items" :key="item.key"><div class="border-t pt-4 mt-4 grid sm:grid-cols-[minmax(0,1fr)_100px_40px] gap-3 items-end">
<div class="min-w-0"><label class="block text-xs text-gray-500 mb-2" :for="'sale-variant-'+item.key">Товар / вариант</label><select class="w-full min-w-0 border rounded-xl p-3" :id="'sale-variant-'+item.key" :name="'items['+index+'][product_variant_id]'" x-model="item.product_variant_id" required><option value="">Выберите товар</option><template x-for="variant in variants" :key="variant.id"><option :value="String(variant.id)" x-text="variant.label"></option></template></select><input type="hidden" :name="'items['+index+'][expected_unit_price]'" :value="price(item)"><p class="text-xs mt-2 text-gray-500" x-text="details(item)"></p></div>
<div><label class="block text-xs text-gray-500 mb-2" :for="'sale-quantity-'+item.key">Количество</label><input type="number" min="1" max="10000" step="1" required class="w-full border rounded-xl p-3" :id="'sale-quantity-'+item.key" :name="'items['+index+'][quantity]'" x-model="item.quantity"></div>
<button type="button" aria-label="Убрать товар" class="border rounded-xl py-3" @click="remove(index)">×</button>
</div></template><button type="button" class="mt-5 text-sm text-green-800 underline" @click="add()">+ Ещё товар</button></div>
</div>
<div class="min-w-0 bg-white border rounded-2xl p-5 self-start space-y-5">
<div><label class="block text-sm mb-2" for="customer_search">Покупатель: имя или телефон</label><div class="flex gap-2"><input id="customer_search" x-model="customerSearch" @keydown.enter.prevent="findCustomer()" class="w-full min-w-0 border rounded-xl p-3"><button type="button" class="border rounded-xl px-3" @click="findCustomer()">Найти</button></div>
<label class="block text-xs text-gray-500 mt-3 mb-2" for="customer_id">Выбранный покупатель</label><select id="customer_id" name="customer_id" x-model="customer" class="w-full min-w-0 border rounded-xl p-3"><option value="">Без покупателя</option><template x-for="person in customers" :key="person.id"><option :value="String(person.id)" x-text="person.name + (person.phone ? ' · '+person.phone : '')"></option></template></select>
@if(auth()->user()->hasPermission('manage_customers'))<a class="text-xs text-green-800 underline mt-2 inline-block" href="{{ route('customers.create') }}" target="_blank" rel="noopener">Добавить клиента</a>@endif
</div>
<div><label class="block text-sm mb-2" for="discount">Скидка на чек, ₸</label><input id="discount" name="discount" value="{{ App\Support\FormInput::old('discount','0') }}" x-model="discount" inputmode="decimal" required class="w-full border rounded-xl p-3"><p class="text-xs text-gray-500 mt-2">Сумма распределяется между товарами. Промокод сохраняется отдельно.</p></div>
<div><label class="block text-sm mb-2" for="payment_method">Способ оплаты</label><select id="payment_method" name="payment_method" class="w-full border rounded-xl p-3">@foreach(['cash'=>'Наличные','card'=>'Карта','kaspi'=>'Kaspi','bank_transfer'=>'Банковский перевод'] as $key=>$label)<option value="{{ $key }}" @selected(App\Support\FormInput::old('payment_method') === $key)>{{ $label }}</option>@endforeach
</select></div>
<div><label class="block text-sm mb-2" for="promo_code">Промокод</label><input id="promo_code" name="promo_code" value="{{ App\Support\FormInput::old('promo_code') }}" maxlength="80" class="w-full border rounded-xl p-3"></div>
<div><label class="block text-sm mb-2" for="marketing_source">Откуда пришёл покупатель</label><input id="marketing_source" name="marketing_source" value="{{ App\Support\FormInput::old('marketing_source') }}" maxlength="160" class="w-full border rounded-xl p-3" placeholder="Например, Instagram"></div>
<div><label class="block text-sm mb-2" for="campaign_id">Подтверждённая кампания</label><select id="campaign_id" name="campaign_id" class="w-full border rounded-xl p-3"><option value="">Не известна</option>@foreach($campaigns as $campaign)<option value="{{ $campaign->id }}" @selected(App\Support\FormInput::old('campaign_id') == $campaign->id)>{{ $campaign->name }}</option>@endforeach
</select></div>
<div><label class="block text-sm mb-2" for="channel_id">Подтверждённый канал</label><select id="channel_id" name="channel_id" class="w-full border rounded-xl p-3"><option value="">Из кампании / не известен</option>@foreach($channels as $channel)<option value="{{ $channel->id }}" @selected(App\Support\FormInput::old('channel_id') == $channel->id)>{{ $channel->name }}</option>@endforeach
</select></div>
<details class="col-span-full"><summary class="cursor-pointer text-sm text-green-800">UTM из ссылки покупателя</summary><div class="grid sm:grid-cols-2 gap-4 mt-4">@foreach(['utm_source','utm_medium','utm_campaign','utm_content'] as $field)<div><label for="{{ $field }}" class="block text-sm mb-2">{{ $field }}</label><input id="{{ $field }}" name="{{ $field }}" maxlength="160" value="{{ App\Support\FormInput::old($field) }}" class="w-full border rounded-xl p-3"></div>@endforeach
</div><p class="text-xs text-gray-500 mt-3">Вводите UTM только из известной ссылки. Неизвестный источник остаётся без атрибуции. Промокод определяет кампанию, скидка вводится отдельно.</p></details>
<div class="border-t pt-5"><div class="flex justify-between text-sm text-gray-500"><span>Товары</span><span x-text="format(subtotal())"></span></div><div class="flex justify-between mt-3 text-xl font-semibold"><span>Итого</span><span x-text="format(total())"></span></div></div>
<button class="w-full bg-[#225b42] text-white rounded-xl py-4 font-semibold disabled:opacity-50" :disabled="submitting || busy || !valid()" x-text="submitting ? 'Оформляем…' : 'Оформить продажу'"></button><p class="text-xs text-gray-500">Управленческий учёт. Фискальный чек выдаётся через вашу ККМ отдельно.</p>
</div></div></form>
@endif

@endsection
