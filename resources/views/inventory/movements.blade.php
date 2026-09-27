@extends('layouts.app')
@section('content')
@include('inventory.nav')
<h1 class="text-3xl font-semibold mb-3">Журнал движений</h1><p class="text-sm text-gray-500 mb-7">Каждая строка объясняет, почему изменился остаток.</p>
@include('inventory.filter')
<div class="bg-white border rounded-2xl overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="p-4">Операция</th><th class="p-4">Место хранения</th><th class="p-4">SKU</th><th class="p-4">Изменение</th><th class="p-4">Время</th></tr></thead><tbody class="divide-y">@forelse($movements as $movement)<tr><td class="p-4 min-w-48">@php
$documentId=$movement->item?->inventory_document_id;
$saleId=$movement->saleItem?->sale_id ?? $movement->saleReturnItem?->saleItem?->sale_id;
$orderId=$movement->onlineOrderItem?->online_order_id;
$sourceUrl=$documentId ? route('stock-documents.show',$documentId) : ($orderId && auth()->user()->hasPermission('manage_online_store') ? route('online.show',$orderId) : ($saleId && auth()->user()->hasPermission('manage_sales') ? route('sales.show',$saleId) : null));
@endphp
@if($sourceUrl)<a class="text-green-800 underline" href="{{ $sourceUrl }}">{{ $movement->type->label() }}</a>@else{{ $movement->type->label() }}@endif
<p class="text-xs text-gray-400 mt-1">{{ $documentId ? 'Документ #'.$documentId : ($orderId ? 'Онлайн-заказ #'.$orderId : ($saleId ? 'Продажа #'.$saleId : 'Складская операция')) }}</p></td><td class="p-4">{{ $movement->location->name }}</td><td class="p-4 whitespace-nowrap">{{ $movement->variant->sku }}</td><td class="p-4 font-semibold {{ $movement->quantity > 0 ? 'text-green-800' : 'text-amber-700' }}">{{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}@if($movement->reserved_quantity)<p class="text-xs mt-1">Резерв {{ $movement->reserved_quantity>0 ? '+' : '' }}{{ $movement->reserved_quantity }}</p>@endif</td><td class="p-4 whitespace-nowrap text-xs text-gray-500">{{ $movement->created_at->timezone(auth()->user()->company->timezone)->format('d.m.Y H:i') }}</td></tr>
@empty
<tr><td colspan="5" class="p-10 text-center text-gray-500">Движений пока нет. Подтвердите первую приёмку.</td></tr>
@endforelse
</tbody></table></div><div class="mt-6">{{ $movements->links() }}</div>
@endsection
