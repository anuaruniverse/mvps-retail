@extends('layouts.app')
@section('content')
@include('inventory.nav')
<div class="flex flex-wrap justify-between gap-4 items-start mb-7"><div><p class="text-xs uppercase tracking-widest text-gray-500">{{ ['draft'=>'Черновик','posted'=>'Проведён','cancelled'=>'Отменён'][$document->status] }}</p><h1 class="text-3xl font-semibold mt-2">{{ $document->type->label() }} #{{ $document->id }}</h1><p class="text-sm text-gray-500 mt-3">{{ $document->sourceLocation->name }}@if($document->destinationLocation) → {{ $document->destinationLocation->name }}
@endif
</p></div><span class="text-sm text-gray-500">{{ $document->document_date->format('d.m.Y') }}</span></div>
<div class="bg-white border rounded-2xl overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="p-4">Товар / SKU</th><th class="p-4">{{ $document->type === App\Enums\InventoryDocumentType::Count ? 'Фактически' : 'Количество' }}</th>@if($document->type === App\Enums\InventoryDocumentType::Count)<th class="p-4">Ожидалось</th><th class="p-4">Разница</th>
@endif
@if($document->type === App\Enums\InventoryDocumentType::Receipt)<th class="p-4">Цена закупки</th>
@endif
</tr></thead><tbody class="divide-y">@foreach($document->items as $item)<tr><td class="p-4 min-w-48"><p class="font-semibold">{{ $item->variant->product->name }}</p><p class="text-xs text-gray-500 mt-1">{{ $item->variant->sku }} · {{ $item->variant->size }} / {{ $item->variant->color }}</p></td><td class="p-4">{{ $item->quantity }}</td>@if($document->type === App\Enums\InventoryDocumentType::Count)<td class="p-4">{{ $item->expected_quantity }}</td><td class="p-4">{{ $item->quantity-$item->expected_quantity }}</td>
@endif
@if($document->type === App\Enums\InventoryDocumentType::Receipt)<td class="p-4 whitespace-nowrap">{{ App\Support\Money::format($item->unit_cost) }}</td>
@endif
</tr>
@endforeach
</tbody></table></div>
@if($document->supplier)<p class="mt-6 text-sm text-gray-500">Поставщик: {{ $document->supplier }}</p>
@endif
@if($document->reason)<p class="mt-4 text-sm text-gray-500">Причина: {{ ['damaged'=>'Повреждение','lost'=>'Утеря','expired'=>'Истёк срок','defect'=>'Брак','other'=>'Другое'][$document->reason] }}</p>
@endif
@if($document->note)<p class="mt-4 text-sm text-gray-500 whitespace-pre-line">{{ $document->note }}</p>
@endif
@if($document->status === 'draft')
@can('update',$document)<div class="flex flex-wrap gap-4 mt-8"><form method="POST" action="{{ route('stock-documents.post',$document) }}">@csrf<button class="bg-[#225b42] text-white rounded-xl px-5 py-3">Подтвердить документ</button></form><form method="POST" action="{{ route('stock-documents.cancel',$document) }}">@csrf<button class="border rounded-xl bg-white px-5 py-3">Отменить черновик</button></form></div><p class="text-xs text-gray-500 mt-4">После подтверждения документ и его движения сохранятся в истории.</p>
@endcan
@else
<p class="mt-6 text-sm text-gray-500">{{ $document->status === 'posted' ? 'Документ проведён. Повторное подтверждение не создаёт новых движений.' : 'Черновик отменён. Остатки не изменялись.' }}</p>
@endif
@endsection
