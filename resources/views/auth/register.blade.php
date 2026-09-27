@extends('layouts.auth')
@section('title', 'Регистрация — MVPs Retail')
@section('form')<p class="text-xs uppercase tracking-widest text-[#678174]">Начните с главного</p><h2 class="text-3xl font-semibold mt-3 mb-7">Создайте свою компанию</h2>
<form method="POST" action="{{ route('register') }}" class="space-y-4">@csrf
@foreach(['name' => 'Ваше имя', 'company_name' => 'Название компании', 'email' => 'Email'] as $key => $label)<div><label for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" type="{{ $key === 'email' ? 'email' : 'text' }}" value="{{ old($key) }}" required maxlength="{{ $key === 'name' ? 120 : ($key === 'company_name' ? 160 : 254) }}" autocomplete="{{ $key === 'email' ? 'email' : ($key === 'name' ? 'name' : 'organization') }}"></div>
@endforeach

<div><label for="password">Пароль</label><input id="password" name="password" type="password" required minlength="10" autocomplete="new-password"><p class="text-xs text-gray-500 mt-2">Минимум 10 символов, буквы и цифры.</p></div>
<div><label for="password_confirmation">Повторите пароль</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
<button class="w-full rounded-xl bg-[#225b42] text-white py-3 font-semibold">Создать компанию →</button></form>
<p class="mt-6 text-sm text-gray-500">Уже есть аккаунт? <a class="text-[#225b42] font-semibold underline" href="{{ route('login') }}">Войти</a></p>
@endsection
