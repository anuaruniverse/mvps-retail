@extends('layouts.app')
@section('content')
<div class="flex flex-wrap gap-4 justify-between mb-7"><h1 class="text-3xl font-semibold">Клиенты</h1>@can('create',App\Models\Customer::class)<a class="bg-[#225b42] text-white rounded-xl px-5 py-3 text-sm" href="{{ route('customers.create') }}">+ Покупатель</a>@endcan
</div>
@if($errors->any())<p class="bg-red-50 text-red-800 p-4 rounded-xl mb-5">{{ $errors->first() }}</p>@endif

<form class="flex flex-wrap gap-3 mb-6"><input aria-label="Поиск клиентов" name="q" value="{{ request('q') }}" placeholder="Имя, телефон или email" class="border rounded-xl p-3 min-w-0"><select aria-label="Статус клиента" name="status" class="border rounded-xl p-3"><option value="">Все клиенты</option><option value="active" @selected(request('status') === 'active')>Активные</option><option value="archived" @selected(request('status') === 'archived')>Архив</option></select><button class="border bg-white rounded-xl px-5 py-3">Найти</button></form>
<div class="bg-white border rounded-2xl divide-y">@forelse($customers as $customer)<a class="block p-5 hover:bg-gray-50" href="{{ route('customers.show',$customer) }}"><div class="flex flex-wrap justify-between gap-3"><h2 class="font-semibold">{{ $customer->name }}</h2><span class="text-xs text-gray-500">{{ $customer->status === 'active' ? 'Активный' : 'Архив' }} · Продаж: {{ $customer->sales_count }}</span></div><p class="text-sm text-gray-500 mt-2 break-words">{{ $customer->phone }} {{ $customer->email }}</p></a>@empty<p class="p-10 text-center text-gray-500">Клиентов пока нет.</p>@endforelse
</div><div class="mt-6">{{ $customers->links() }}</div>
@endsection
