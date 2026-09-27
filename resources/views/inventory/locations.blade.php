@extends('layouts.app')
@section('content')
@include('inventory.nav')
<div class="flex flex-wrap justify-between gap-4 items-center mb-7"><h1 class="text-3xl font-semibold">Магазины и склады</h1>@can('create', App\Models\InventoryLocation::class)<a href="{{ route('locations.create') }}" class="bg-[#225b42] text-white rounded-xl px-5 py-3 text-sm">+ Добавить</a>
@endcan
</div><div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-5">@forelse($locations as $location)<section class="min-w-0 bg-white border rounded-2xl p-6"><p class="text-xs text-gray-400">{{ $location->kind === 'store' ? 'Магазин' : 'Склад' }} · {{ $location->status === 'active' ? 'Активный' : 'Неактивный' }}</p><h2 class="text-xl font-semibold mt-3 break-words">{{ $location->name }}</h2><p class="text-sm text-gray-500 mt-3">{{ ($location->store ?? $location->warehouse)->address ?? 'Адрес не указан' }}</p><div class="mt-6 flex flex-wrap gap-4 text-sm"><a class="text-green-800 underline" href="{{ route('inventory.index',['location'=>$location->id]) }}">Остатки</a>@can('update',$location)<a class="text-gray-500 underline" href="{{ route('locations.edit',$location) }}">Изменить</a>
@endcan
</div></section>
@empty
<section class="sm:col-span-2 xl:col-span-3 p-10 rounded-2xl border border-dashed text-center bg-white"><h2 class="font-semibold text-xl">Добавьте первое место хранения</h2><p class="text-gray-500 mt-3">Магазин хранит собственный товар. Центральный склад — отдельное место хранения.</p></section>
@endforelse
</div><div class="mt-6">{{ $locations->links() }}</div>
@endsection
