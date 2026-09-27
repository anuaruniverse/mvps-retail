@extends('layouts.app')
@section('content')
@include('catalog.nav')
<section class="bg-white border rounded-2xl p-8 max-w-2xl"><p class="text-xs text-gray-400">Поиск по штрихкоду</p><h1 class="text-2xl font-semibold mt-3">Штрихкод не найден</h1><p class="text-gray-500 mt-4">{{ $barcode }}</p><p class="text-sm text-gray-500 mt-3">Создайте товар или откройте существующий товар и добавьте вариант с этим штрихкодом.</p>@can('create', App\Models\Product::class)<a href="{{ route('products.create') }}" class="inline-block bg-[#225b42] text-white rounded-xl px-5 py-3 mt-6">Создать товар</a>
@endcan
<a href="{{ route('products.index') }}" class="inline-block text-green-800 underline ml-4 mt-6">Открыть каталог</a></section>
@endsection
