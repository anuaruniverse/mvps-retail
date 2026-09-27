@extends('layouts.app')
@section('content')
@include('inventory.nav')
<div class="flex flex-wrap justify-between items-center gap-4 mb-7"><h1 class="text-3xl font-semibold">Складские документы</h1>@can('create', App\Models\InventoryDocument::class)<a href="{{ route('stock-documents.create') }}" class="bg-[#225b42] text-white rounded-xl px-5 py-3 text-sm">+ Новый документ</a>
@endcan
</div><form class="flex flex-wrap gap-3 mb-6"><select aria-label="Тип документа" name="type" class="border rounded-xl bg-white p-3"><option value="">Все операции</option>@foreach(App\Enums\InventoryDocumentType::cases() as $type)<option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>
@endforeach
</select><select aria-label="Статус документа" name="status" class="border rounded-xl bg-white p-3"><option value="">Все статусы</option>@foreach(['draft'=>'Черновик','posted'=>'Проведён','cancelled'=>'Отменён'] as $key=>$label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
@endforeach
</select><button class="border rounded-xl bg-white px-5 py-3">Показать</button></form><div class="border rounded-2xl bg-white divide-y">@forelse($documents as $document)<a class="block p-5 hover:bg-gray-50" href="{{ route('stock-documents.show',$document) }}"><div class="flex flex-wrap justify-between gap-3"><h2 class="font-semibold">{{ $document->type->label() }} #{{ $document->id }}</h2><span class="text-xs text-gray-500">{{ ['draft'=>'Черновик','posted'=>'Проведён','cancelled'=>'Отменён'][$document->status] }}</span></div><p class="text-sm text-gray-500 mt-2">{{ $document->sourceLocation->name }}@if($document->destinationLocation) → {{ $document->destinationLocation->name }}
@endif
</p><p class="text-xs text-gray-400 mt-2">{{ $document->document_date->format('d.m.Y') }} · Позиций: {{ $document->items_count }}</p></a>
@empty
<p class="p-10 text-center text-gray-500">Нет складских документов.</p>
@endforelse
</div><div class="mt-6">{{ $documents->links() }}</div>
@endsection
