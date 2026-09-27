<div class="flex flex-wrap gap-3 mb-7 text-sm">
@foreach(['products.index'=>'Каталог', 'categories'=>'Категории', 'brands'=>'Бренды'] as $key=>$label)
<a class="rounded-full border bg-white px-4 py-2" href="{{ $key === 'products.index' ? route($key) : route('taxonomy.index', $key) }}">{{ $label }}</a>
@endforeach
</div>
@if($errors->any())
<div role="alert" class="mb-6 rounded-xl bg-red-50 text-red-700 p-4">@foreach($errors->all() as $error)<p>{{ $error }}</p>
@endforeach
</div>
@endif
