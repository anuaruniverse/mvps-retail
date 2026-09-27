@extends('layouts.base')
@section('title', $shop->title)
@section('body')
<header class="bg-white border-b"><div class="max-w-6xl mx-auto px-5 py-6 flex items-center justify-between gap-4"><a class="text-xl font-semibold break-words min-w-0" href="{{ route('shop.index',$shop->slug) }}">{{ $shop->title }}</a><a class="shrink-0 rounded-full border px-4 py-2 text-sm" href="{{ route('shop.cart',$shop->slug) }}">Корзина · {{ collect(session('shop.'.$shop->id.'.cart',[]))->sum('quantity') }}</a></div></header>
<main class="max-w-6xl mx-auto px-5 py-8 md:py-12">
@if(session('status'))<p role="status" class="bg-green-50 text-green-800 rounded-xl p-4 mb-6">{{ session('status') }}</p>@endif
@if($errors->any())<div role="alert" class="bg-red-50 text-red-800 rounded-xl p-4 mb-6">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@yield('content')
</main>
<footer class="max-w-6xl mx-auto p-5 mt-10 border-t text-sm text-gray-500 space-y-2"><p>{{ $shop->title }} @if($shop->contact_phone) · {{ $shop->contact_phone }}@endif</p><p>Оплата при получении · Суммы в тенге</p><p class="text-xs">Работает на MVPs Retail</p></footer>
@endsection
