@extends('layouts.app')
@section('title', 'Товары — MVPs Retail')
@section('content')
@include('catalog.nav')
<div class="flex flex-wrap items-center justify-between gap-4 mb-7"><div><p class="text-xs text-gray-500 uppercase tracking-widest">Единый каталог</p><h1 class="text-3xl font-semibold mt-2">Товары <span class="text-gray-400">{{ $products->total() }}</span></h1></div>
@can('create', App\Models\Product::class)<a class="rounded-xl bg-[#225b42] text-white px-5 py-3 text-sm" href="{{ route('products.create') }}">+ Добавить товар</a>
@endcan
</div>
<form action="{{ route('catalog.barcode') }}" class="bg-[#183e30] text-white p-5 rounded-2xl flex flex-wrap gap-3 items-end mb-5"><div class="flex-1 min-w-48"><label for="barcode">Сканер штрихкода</label><input id="barcode" name="barcode" placeholder="Сканируйте код и нажмите Enter" class="text-gray-800" required maxlength="64" autocomplete="off"></div><button class="rounded-xl border border-white/30 px-5 py-3">Найти →</button></form>
<form class="grid sm:grid-cols-4 gap-3 mb-6"><input aria-label="Поиск товаров" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Название или SKU"><select aria-label="Категория" name="category" class="rounded-xl border bg-white p-3"><option value="">Все категории</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(($filters['category'] ?? '') == $category->id)>{{ $category->name }}</option>
@endforeach
</select><select name="status" aria-label="Статус" class="rounded-xl border bg-white p-3"><option value="">Все статусы</option>@foreach(['active'=>'Активный','draft'=>'Черновик','archived'=>'Архив'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
@endforeach
</select><button class="rounded-xl border bg-white px-5 py-3 text-sm">Применить фильтры</button></form>
<div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-5">
@forelse($products as $product)
<a href="{{ route('products.show', $product) }}" class="bg-white border rounded-2xl overflow-hidden hover:border-green-700 transition-colors">
<div class="aspect-[4/3] bg-[#ecefeb] flex items-center justify-center">@if($product->primaryImage)<img class="w-full h-full object-contain" loading="lazy" src="{{ route('images.show', [$product, $product->primaryImage, 'thumbnail'=>1]) }}" alt="{{ $product->name }}">
@else
<span class="text-gray-400 text-sm">Нет изображения</span>
@endif
</div><div class="p-5"><div class="flex justify-between gap-3"><p class="text-xs text-gray-400">{{ $product->category?->name ?? 'Без категории' }}</p><span class="text-xs text-gray-500">{{ ['active'=>'Активный','draft'=>'Черновик','archived'=>'Архив'][$product->status] }}</span></div><h2 class="mt-2 font-semibold text-lg">{{ $product->name }}</h2><p class="text-sm text-gray-500 mt-2">{{ $product->brand?->name }} · {{ $product->sku_base }}</p><p class="text-xs text-green-700 mt-4">Вариантов: {{ $product->variants_count }} →</p></div></a>
@empty
<div class="sm:col-span-2 xl:col-span-3 rounded-2xl border border-dashed bg-white p-12 text-center"><h2 class="text-xl font-semibold">Товары не найдены</h2><p class="text-gray-500 mt-3">Добавьте первый товар или измените фильтры поиска.</p></div>
@endforelse
</div><div class="mt-7">{{ $products->links() }}</div>
@endsection
