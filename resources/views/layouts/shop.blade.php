@extends('layouts.base')
@section('title', $shop->title)
@section('body')
<div class="storefront">
<a href="#shop-content" class="skip-link">Перейти к каталогу</a>
<div class="store-topline">@if(request()->attributes->get('demo_read_only'))DEMO · Учебная витрина · Только просмотр@else Выбирайте спокойно. Резерв на {{ $shop->reservation_hours }} ч. · Оплата при получении@endif</div>
<header class="store-header"><div class="store-nav"><a class="store-brand" href="{{ route('shop.index',$shop->slug) }}">{{ $shop->title }}<small>ВЕЩИ С ХАРАКТЕРОМ.</small></a><nav class="store-links" aria-label="Меню магазина"><a href="{{ route('shop.index',$shop->slug) }}#collection">Коллекция</a><a href="{{ route('shop.index',$shop->slug) }}#about">О магазине</a><a href="#store-contacts">Получение и контакты</a></nav><a class="store-cart" href="{{ route('shop.cart',$shop->slug) }}" aria-label="Корзина · {{ collect(session('shop.'.$shop->id.'.cart',[]))->sum('quantity') }}"><x-icon name="bag"/><span>Корзина</span><span class="cart-count">{{ collect(session('shop.'.$shop->id.'.cart',[]))->sum('quantity') }}</span></a></div><nav class="store-mobile-links" aria-label="Навигация магазина на телефоне"><a href="{{ route('shop.index',$shop->slug) }}#collection">Коллекция</a><a href="{{ route('shop.index',$shop->slug) }}#about">О магазине</a><a href="#store-contacts">Получение</a></nav></header>
<main id="shop-content" tabindex="-1">
@if(session('status') || $errors->any())<div class="store-container" style="padding-top:20px;padding-bottom:0">@if(session('status'))<p role="status" class="ui-notice success">{{ session('status') }}</p>@endif @if($errors->any())<div role="alert" class="bg-red-50 text-red-800 rounded-xl p-4 mb-6">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif</div>@endif
@if(request()->routeIs('shop.index'))@yield('content')@else<div class="store-container reveal-on-load">@yield('content')</div>@endif
</main>
<footer class="store-footer" id="store-contacts"><div class="store-footer-inner"><div class="store-footer-top"><div><a class="store-footer-brand" href="{{ route('shop.index',$shop->slug) }}">{{ $shop->title }}</a><p>Меньше случайных вещей.<br>Больше вашего стиля.</p></div><div><span class="eyebrow">Получение заказа</span><p>@if($shop->pickup_enabled)Самовывоз: {{ $shop->pickup_instructions ?: $shop->location->name }}<br>@endif @if($shop->delivery_enabled)Доставка — по согласованию с магазином.<br>@endif @if($shop->contact_phone){{ $shop->contact_phone }}@endif</p></div></div><div class="store-footer-bottom"><span>© {{ date('Y') }} · {{ $shop->title }}</span><span>Powered by MVPs Retail</span></div></div></footer>
</div>
@endsection
