@extends('layouts.app')
@section('content')
@include('catalog.nav')
<div class="flex flex-wrap justify-between items-center gap-4 mb-7"><div><p class="text-xs text-gray-500">{{ $product->sku_base }} · {{ ['active'=>'Активный','draft'=>'Черновик','archived'=>'Архив'][$product->status] }}</p><h1 class="text-3xl font-semibold mt-2">{{ $product->name }}</h1><p class="text-sm text-gray-500 mt-3">{{ $product->brand?->name ?? 'Без бренда' }} / {{ $product->category?->name ?? 'Без категории' }}</p></div>@can('update', $product)<a class="rounded-xl border bg-white px-5 py-3 text-sm" href="{{ route('products.edit', $product) }}">Редактировать</a>
@endcan
</div>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6"><section class="min-w-0 bg-white border rounded-2xl p-6"><h2 class="font-semibold">Фотографии</h2><p class="text-xs text-gray-500 mt-2">Первое фото — основное. До 8 изображений.</p><div class="grid grid-cols-2 gap-3 mt-5">@forelse($product->images as $image)<a href="{{ route('images.show', [$product, $image]) }}" target="_blank" rel="noopener"><img loading="lazy" class="w-full aspect-square object-contain rounded-xl bg-gray-50" src="{{ route('images.show', [$product, $image, 'thumbnail'=>1]) }}" alt="{{ $product->name }}"></a>
@empty
<p class="text-sm text-gray-400 col-span-2">Фото пока нет</p>
@endforelse
</div>@can('update', $product)<form method="POST" enctype="multipart/form-data" action="{{ route('images.store', $product) }}" class="mt-6 space-y-3">@csrf<label for="image">Добавить фото</label><input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp" required><p class="text-xs text-gray-500">JPG, PNG, WebP · до 4 МБ · до 2400 × 2400 px</p><button class="border rounded-xl px-4 py-2 text-sm">Загрузить</button></form>
@endcan
</section><section class="min-w-0 lg:col-span-2 bg-white border rounded-2xl p-6"><div class="flex flex-wrap justify-between gap-4 items-center"><div><h2 class="font-semibold text-xl">Размеры и цвета</h2><p class="text-xs text-gray-500 mt-2">Каждый вариант — отдельный SKU и штрихкод</p></div>@can('update', $product)<a class="rounded-xl bg-[#225b42] text-white px-4 py-3 text-sm" href="{{ route('variants.create', $product) }}">+ Вариант</a>
@endcan
</div><div class="overflow-x-auto mt-6"><table class="w-full text-sm text-left"><thead class="text-xs text-gray-400 border-b"><tr><th class="py-3 pr-4">Вариант / SKU</th><th class="py-3 pr-4">Закупка</th><th class="py-3 pr-4">Продажа</th><th class="py-3">Статус</th></tr></thead><tbody>@forelse($product->variants as $variant)<tr class="border-b"><td class="py-4 pr-4"><a class="text-green-800 font-medium" href="{{ route('variants.edit', [$product, $variant]) }}">{{ $variant->size }} / {{ $variant->color }}</a><p class="text-xs text-gray-500 mt-1">{{ $variant->sku }}</p><p class="text-xs text-gray-400 mt-1">{{ $variant->barcode ?? 'Без штрихкода' }}</p></td><td class="py-4 pr-4 whitespace-nowrap">{{ App\Support\Money::format($variant->purchase_price) }}</td><td class="py-4 pr-4 whitespace-nowrap">{{ App\Support\Money::format($variant->selling_price) }}@if($variant->compare_price)<p class="text-xs text-gray-400 line-through">{{ App\Support\Money::format($variant->compare_price) }}</p>
@endif
</td><td class="py-4 text-xs text-gray-500">{{ $variant->status === 'active' ? 'Активный' : 'Архив' }}</td></tr>
@empty
<tr><td colspan="4" class="py-10 text-center text-gray-500">Добавьте первый размер и цвет.</td></tr>
@endforelse
</tbody></table></div></section></div>
@if($product->description)<section class="mt-6 bg-white rounded-2xl border p-6"><h2 class="font-semibold">Описание</h2><p class="mt-3 text-sm text-gray-500 whitespace-pre-line">{{ $product->description }}</p></section>
@endif
<div class="mt-6 flex flex-wrap gap-5 text-sm text-gray-500"><span>Сезон: {{ $product->season ?? '—' }}</span><span>Коллекция: {{ $product->collection ?? '—' }}</span><span>Поставщик: {{ $product->supplier ?? '—' }}</span></div>
@can('delete', $product)
@if($product->status !== 'archived')<form method="POST" action="{{ route('products.destroy', $product) }}" class="mt-8">@csrf @method('DELETE')<button class="text-sm underline text-gray-500">Перенести товар в архив</button><p class="text-xs text-gray-400 mt-2">Товар и варианты сохранятся. Вернуть товар можно через редактирование статуса.</p></form>
@endif
@endcan
@endsection
