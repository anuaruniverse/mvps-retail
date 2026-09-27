@extends('layouts.app')
@section('content')<p class="text-xs uppercase tracking-widest text-gray-500">Рабочее пространство</p><h1 class="text-3xl font-semibold mt-3">Здравствуйте, {{ auth()->user()->name }}.</h1><p class="text-gray-500 mt-3">Компания создана. Это начало вашей системы управления розницей.</p>
<div class="mt-8 bg-white border border-gray-200 rounded-2xl p-7"><span class="text-xs bg-green-50 text-green-800 px-3 py-1 rounded-full">Новая компания</span><h2 class="text-xl font-semibold mt-5">Ваше пространство готово</h2><p class="text-gray-500 mt-3">Авторизация, компания и права доступа настроены. Добавьте товары, размеры и цвета в единый каталог.</p><div class="mt-6 text-sm grid sm:grid-cols-3 gap-5"><div><p class="text-gray-400">Ваша роль</p><p class="font-semibold mt-1">{{ auth()->user()->role?->label ?? 'Не назначена' }}</p></div><div><p class="text-gray-400">Валюта</p><p class="font-semibold mt-1">{{ auth()->user()->company->currency }}</p></div><div><p class="text-gray-400">Часовой пояс</p><p class="font-semibold mt-1">{{ auth()->user()->company->timezone }}</p></div></div></div>
@if(auth()->user()->hasPermission('manage_products'))
<a href="{{ route('products.index') }}" class="inline-block mt-6 mr-3 rounded-xl bg-[#225b42] text-white px-5 py-3 text-sm">Открыть каталог →</a>
@endif
@if(auth()->user()->hasPermission('manage_settings'))<a href="{{ route('company.edit', auth()->user()->company_id) }}" class="inline-block mt-6 rounded-xl bg-[#225b42] text-white px-5 py-3 text-sm">Заполнить профиль компании →</a>
@endif

@endsection
