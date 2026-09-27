@extends('layouts.app')
@section('content')
@include('catalog.nav')
<h1 class="text-3xl font-semibold mb-7">{{ $kind === 'brands' ? 'Бренды' : 'Категории' }}</h1>
@can('create', $kind === 'brands' ? App\Models\Brand::class : App\Models\Category::class)
@if($kind === 'categories')<form method="POST" action="{{ route('catalog.defaults') }}" class="mb-6">@csrf<button class="border rounded-xl bg-white px-4 py-3 text-sm">Добавить 10 стандартных категорий одежды</button></form>
@endif
<form method="POST" action="{{ route('taxonomy.store', $kind) }}" class="bg-white border rounded-2xl p-6 mb-6">@csrf<div class="grid sm:grid-cols-2 gap-4"><div><label for="name">Название</label><input id="name" name="name" value="{{ old('name') }}" maxlength="120" required></div><div><label for="description">Описание</label><input id="description" name="description" value="{{ old('description') }}" maxlength="3000"></div></div><input type="hidden" name="status" value="active"><button class="mt-4 rounded-xl bg-[#225b42] text-white px-5 py-3 text-sm">Добавить</button></form>
@endcan
<div class="bg-white border rounded-2xl divide-y">@forelse($items as $item)<div class="p-5 flex justify-between gap-4"><div><h2 class="font-semibold">{{ $item->name }}</h2><p class="text-sm text-gray-500 mt-1">{{ $item->description }}</p><p class="text-xs text-gray-400 mt-1">{{ $item->status === 'active' ? 'Активный' : 'Архив' }}</p></div>@can('update', $item)<a class="text-sm text-green-800 underline" href="{{ route('taxonomy.edit', [$kind, $item->id]) }}">Изменить</a>
@endcan
</div>
@empty
<p class="p-8 text-gray-500 text-center">Здесь пока нет записей.</p>
@endforelse
</div><div class="mt-6">{{ $items->links() }}</div>
@endsection
