@extends('layouts.base')
@section('body')
<main class="min-h-screen grid lg:grid-cols-2">
<section class="bg-[#183e30] text-white p-8 lg:p-16 flex flex-col justify-between"><a href="{{ route('home') }}" class="font-semibold text-2xl">mvps<span class="text-[#a7d5b5]">.</span> <span class="text-sm font-normal opacity-70">retail</span></a><div class="py-12"><span class="text-[#a7d5b5] text-xs uppercase tracking-[.2em]">Retail operating system</span><h1 class="text-4xl lg:text-6xl leading-tight font-semibold mt-5">Весь магазин.<br>Одна система.</h1><p class="text-white/60 mt-6 max-w-md">Товары, склад, продажи и прибыль — в единой картине вашего бизнеса.</p></div><p class="text-white/40 text-sm">Создано для розницы в Казахстане</p></section>
<section class="p-8 lg:p-16 flex items-center justify-center"><div class="w-full max-w-md">@if($errors->any())<div role="alert" class="p-4 mb-6 bg-red-50 text-red-700 rounded-xl">@foreach($errors->all() as $error)<p>{{ $error }}</p>
@endforeach
</div>
@endif
 @yield('form')</div></section>
</main>

@endsection
