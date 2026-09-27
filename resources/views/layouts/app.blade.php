@extends('layouts.base')
@section('body')
<div x-data="{ menu: false }" class="min-h-screen lg:flex">
<div class="lg:hidden bg-white border-b p-4 flex justify-between items-center"><a href="{{ route('workspace') }}" class="font-bold text-xl">mvps. retail</a><button @click="menu = !menu" :aria-expanded="menu" aria-controls="sidebar" class="border rounded-lg px-3 py-2">Меню</button></div>
<aside id="sidebar" :class="menu ? 'block' : 'hidden'" x-cloak class="lg:block lg:w-64 bg-white border-r border-gray-200 p-6 shrink-0"><a href="{{ route('workspace') }}" class="text-2xl font-semibold">mvps<span class="text-[#358260]">.</span> <span class="text-xs text-gray-500">retail</span></a>
<div class="mt-9 border rounded-xl p-3"><p class="text-xs text-gray-400 mb-1">Ваша компания</p><p class="font-semibold text-sm break-words">{{ auth()->user()->company->name }}</p>@if(auth()->user()->company->is_demo)<span class="text-xs text-amber-700">DEMO</span>
@endif
</div>
<nav aria-label="Основное меню" class="mt-7 space-y-2 text-sm"><a class="block rounded-lg px-3 py-3 {{ request()->routeIs('workspace') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('workspace') }}">Рабочее пространство</a>
@if(auth()->user()->hasPermission('view_dashboard'))<a class="block rounded-lg px-3 py-3 {{ request()->routeIs('dashboard') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('dashboard') }}">Обзор бизнеса</a>
@endif

@if(auth()->user()->hasPermission('manage_products'))
<a class="block rounded-lg px-3 py-3 {{ request()->routeIs('products.*', 'variants.*', 'taxonomy.*') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('products.index') }}">Товары</a>
@endif
@if(auth()->user()->hasPermission('manage_inventory'))
<a class="block rounded-lg px-3 py-3 {{ request()->routeIs('inventory.*', 'locations.*', 'stock-documents.*') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('inventory.index') }}">Склад</a>
@endif
@if(auth()->user()->hasPermission('manage_sales'))<a class="block rounded-lg px-3 py-3 {{ request()->routeIs('pos', 'sales.*') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('pos') }}">Продажи / POS</a>@endif
@if(auth()->user()->hasPermission('manage_customers'))<a class="block rounded-lg px-3 py-3 {{ request()->routeIs('customers.*') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('customers.index') }}">Клиенты</a>@endif
@if(auth()->user()->hasPermission('view_dashboard'))<a class="block rounded-lg px-3 py-3 {{ request()->routeIs('analytics.*') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('analytics.products') }}">Аналитика</a>@endif
@if(auth()->user()->hasPermission('manage_marketing'))<a class="block rounded-lg px-3 py-3 {{ request()->routeIs('marketing.*') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('marketing.index') }}">Маркетинг</a>@endif
@if(auth()->user()->hasPermission('manage_online_store'))<a class="block rounded-lg px-3 py-3 {{ request()->routeIs('online.*') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('online.index') }}">Интернет-магазин</a>@endif
@foreach(['AI Copilot'] as $module)<div class="px-3 py-2.5 text-gray-400 flex justify-between"><span>{{ $module }}</span><span class="text-[10px]">Скоро</span></div>
@endforeach

@if(auth()->user()->hasPermission('manage_settings'))<a class="block rounded-lg px-3 py-3 {{ request()->routeIs('company.*') ? 'bg-green-50 text-green-800' : '' }}" href="{{ route('company.edit', auth()->user()->company_id) }}">Настройки</a>
@endif
</nav>
</aside>
<div class="flex-1 min-w-0"><header class="bg-white border-b px-6 lg:px-10 py-5 flex gap-3 justify-between items-center"><span class="text-sm text-gray-500">Весь магазин. Одна система.</span><form method="POST" action="{{ route('logout') }}">@csrf<button class="text-sm text-gray-600 underline">Выйти</button></form></header><main class="p-6 lg:p-10 max-w-7xl">@if(session('status'))<p role="status" class="bg-green-50 rounded-xl p-4 mb-6 text-green-800">{{ session('status') }}</p>
@endif
 @yield('content')</main></div></div>

@endsection
