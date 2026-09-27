@if($hasSampleData ?? false)
<p class="bg-amber-50 text-amber-800 border rounded-xl p-4 mb-5 text-sm" role="note">В этой компании есть тестовые данные. Товары, магазины и покупатели с отметкой [ТЕСТ] вымышлены; их продажи включены в показатели.</p>
@endif
<nav class="flex flex-wrap gap-2 mb-7 text-sm" aria-label="Аналитика">
@foreach(['dashboard'=>'Обзор','analytics.products'=>'Товары','analytics.stores'=>'Магазины','analytics.employees'=>'Продавцы','analytics.low'=>'Мало товара','analytics.dead'=>'Залежавшийся товар','analytics.sizes'=>'Размеры','analytics.colors'=>'Цвета'] as $route=>$label)
<a class="border rounded-full px-4 py-2 {{ request()->routeIs($route) ? 'bg-green-50 text-green-800 border-green-700' : 'bg-white text-gray-600' }}" href="{{ route($route,isset($period) ? $period->query() : []) }}">{{ $label }}</a>
@endforeach

@if(auth()->user()->hasPermission('manage_settings'))
<a class="border rounded-full px-4 py-2 bg-white text-gray-600" href="{{ route('analytics.settings') }}">Пороги</a>
@endif

</nav>
@if($errors->any())
<div class="bg-red-50 text-red-800 rounded-xl p-4 mb-6" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach

</ul></div>
@endif
