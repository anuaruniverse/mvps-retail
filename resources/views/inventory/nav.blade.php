<div class="flex flex-wrap gap-3 mb-7 text-sm">
@foreach(['inventory.index'=>'Остатки','stock-documents.index'=>'Документы','inventory.movements'=>'Движения','locations.index'=>'Магазины и склады'] as $route=>$label)
<a class="rounded-full border bg-white px-4 py-2 {{ request()->routeIs($route) ? 'text-green-800 border-green-700' : '' }}" href="{{ route($route) }}">{{ $label }}</a>
@endforeach
</div>
@if($errors->any())<div role="alert" class="mb-6 rounded-xl bg-red-50 text-red-700 p-4">@foreach($errors->all() as $error)<p>{{ $error }}</p>
@endforeach
</div>
@endif
