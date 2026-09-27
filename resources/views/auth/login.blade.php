@extends('layouts.auth')
@section('title', 'Вход — MVPs Retail')
@section('form')<p class="text-xs uppercase tracking-widest text-[#678174]">С возвращением</p><h2 class="text-3xl font-semibold mt-3">Войти в свой магазин</h2><p class="text-gray-500 mt-3 mb-8">Продолжите работу в MVPs Retail.</p>
<form method="POST" action="{{ route('login') }}" class="space-y-5">@csrf
<div><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" autofocus></div>
<div><label for="password">Пароль</label><input id="password" name="password" type="password" required autocomplete="current-password"></div>
<button class="w-full rounded-xl bg-[#225b42] text-white py-3 font-semibold">Войти →</button></form>
<p class="mt-6 text-sm text-gray-500">Нет аккаунта? <a class="text-[#225b42] font-semibold underline" href="{{ route('register') }}">Создать компанию</a></p>
@endsection
