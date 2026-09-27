@extends('layouts.app')
@section('title','Склад — MVPs Retail')
@section('content')
@include('inventory.nav')
<div class="flex flex-wrap justify-between items-center gap-4 mb-7"><div><p class="text-xs uppercase tracking-widest text-gray-500">Товар под контролем</p><h1 class="text-3xl font-semibold mt-2">Остатки</h1><p class="text-sm text-gray-500 mt-3">Наличие и доступное количество по каждому SKU.</p></div>@can('create', App\Models\InventoryDocument::class)<a href="{{ route('stock-documents.create') }}" class="bg-[#225b42] text-white rounded-xl px-5 py-3 text-sm">+ Складской документ</a>
@endcan
</div>
@include('inventory.filter')
<div class="rounded-2xl border bg-white overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="p-4">Товар / SKU</th><th class="p-4">В наличии</th><th class="p-4">В резерве</th><th class="p-4">Доступно</th><th class="p-4">Порог</th></tr></thead><tbody class="divide-y">@forelse($variants as $variant)<tr><td class="p-4 min-w-48"><p class="font-semibold">{{ $variant->product->name }}</p><p class="text-xs text-gray-500 mt-1">{{ $variant->size }} / {{ $variant->color }} · {{ $variant->sku }}</p></td><td class="p-4">{{ $variant->on_hand }}</td><td class="p-4">{{ $variant->reserved }}</td><td class="p-4 font-semibold {{ $variant->reorder_point > 0 && $variant->available <= $variant->reorder_point ? 'text-amber-700' : 'text-green-800' }}">{{ $variant->available }}</td><td class="p-4">{{ $variant->reorder_point ?: '—' }}</td></tr>
@empty
<tr><td colspan="5" class="p-10 text-center text-gray-500">Товары не найдены. Создайте варианты в каталоге или измените фильтры.</td></tr>
@endforelse
</tbody></table></div><p class="text-xs text-gray-400 mt-4">Без фильтра места хранения показана сумма по всем магазинам и складам. Порог пополнения задаётся в карточке варианта.</p><div class="mt-6">{{ $variants->links() }}</div>
@endsection
