@extends('layouts.auth')
@section('title','Посмотреть Demo — MVPs Retail')
@section('form')
<p class="eyebrow text-green-700 mb-4">MVPs Demo Fashion · Astana</p>
<h2 class="text-3xl">Бизнес, который можно изучить.</h2>
<p class="mt-5 text-sm text-gray-600 leading-relaxed">Три магазина, склад и шесть месяцев истории. Пройдите от продажи к прибыли и узнайте, какие действия предлагают данные.</p>
<ul class="my-7 space-y-3 text-sm text-gray-600"><li>150 моделей и 750 SKU</li><li>2 500 продаж и 600 вымышленных покупателей</li><li>10 сценариев: от дефицита размеров до эффективности рекламы</li></ul>
@if($ready)<form method="POST" action="{{ route('demo.enter') }}">@csrf<button class="ui-button w-full">Войти в Demo <x-icon name="arrow"/></button></form>@else<p role="status" class="ui-notice">Демо ещё не подготовлено. Администратор скоро добавит данные.</p>@endif
<p class="mt-4 text-xs text-gray-500 leading-relaxed">Без регистрации. Только просмотр. Все операции вымышлены.@auth Вход переключит текущую сессию в демо-компанию.@endauth</p>
<a href="{{ route('home') }}" class="inline-block mt-6 text-sm underline">На главную</a>
@endsection
