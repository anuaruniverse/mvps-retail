@extends('layouts.app')
@section('title','Пороги аналитики — MVPs Retail')
@section('content')
@include('analytics.nav')
<h1 class="text-3xl font-semibold mb-3">Пороги аналитики</h1><p class="text-sm text-gray-500 mb-7">Настройки применяются к отчётам вашей компании. Скорость продаж нормируется на 30 дней.</p>
<form method="POST" action="{{ route('analytics.settings.update') }}" class="bg-white border rounded-2xl p-6 space-y-5 max-w-2xl">@csrf @method('PATCH')
@foreach(['analytics_dead_days'=>'Залежавшийся товар: дней без продаж','analytics_fast_units'=>'Быстрая продажа: от единиц за 30 дней','analytics_normal_units'=>'Нормальная продажа: от единиц за 30 дней'] as $field=>$label)
<div><label for="{{ $field }}" class="block text-sm mb-2">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="number" min="1" max="{{ $field==='analytics_dead_days' ? 730 : 1000000 }}" value="{{ App\Support\FormInput::old($field,$company->$field) }}" required class="border rounded-xl p-3 w-full" @disabled($company->is_demo)></div>
@endforeach

<p class="text-xs text-gray-500">Нормальный порог не может превышать быстрый. Для SKU без продаж отсчёт залежалости начинается с первого положительного складского движения. Пороги низкого остатка задаются отдельно для каждого варианта.</p>
@can('update',$company)
<button class="bg-[#225b42] text-white rounded-xl px-5 py-3">Сохранить пороги</button>
@endcan

</form>
@endsection
