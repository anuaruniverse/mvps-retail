<nav class="flex flex-wrap gap-2 text-sm mb-7" aria-label="Маркетинг">
@foreach(['marketing.index'=>'Результаты','channels'=>'Каналы','campaigns'=>'Кампании','marketing.spends'=>'Расходы'] as $key=>$label)
<a class="border rounded-full px-4 py-2 bg-white" href="{{ in_array($key,['channels','campaigns']) ? route('marketing.records',['kind'=>$key]) : route($key) }}">{{ $label }}</a>
@endforeach
</nav>
@if($errors->any())
<div class="bg-red-50 text-red-800 p-4 rounded-xl mb-6" role="alert"><ul>
@foreach($errors->all() as $error)
<li>{{ $error }}</li>
@endforeach
</ul></div>
@endif
