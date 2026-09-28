@extends('layouts.app')
@section('title','Моя компания — MVPs Retail')
@section('content')
<div class="page-heading"><div><p class="eyebrow">Ваше рабочее пространство</p><h1>Здравствуйте, {{ auth()->user()->name }}.</h1><p>Всё для работы магазина — в одном месте.</p></div><span class="rule-engine-badge">{{ auth()->user()->role?->label ?? 'Не назначена' }}</span></div>
<div class="workspace-welcome"><div><p class="eyebrow">MVPs Retail / {{ auth()->user()->company->currency }}</p><h2>Ваш бизнес.<br>Под вашим контролем.</h2><p>{{ auth()->user()->company->name }} · {{ auth()->user()->company->timezone }}</p>@if(auth()->user()->hasPermission('view_dashboard'))<a class="store-cta" href="{{ route('ai.index') }}">Спросить ИИ-помощника <x-icon name="arrow"/></a>@endif</div><div class="welcome-orbit" aria-hidden="true"><span>Товары</span><span>Продажи</span><strong>mvps.</strong><span>Решения</span><span>Клиенты</span></div></div>
<div class="workspace-shortcuts">@foreach([
['permission'=>'manage_products','route'=>'products.index','icon'=>'box','title'=>'Единый каталог','description'=>'Товары, фотографии, размеры и цвета.'],
['permission'=>'manage_sales','route'=>'pos','icon'=>'bag','title'=>'Начать продажу','description'=>'Быстро найти товар и оформить покупку.'],
['permission'=>'manage_inventory','route'=>'inventory.index','icon'=>'stock','title'=>'Проверить склад','description'=>'Наличие, резервы и движение товаров.'],
['permission'=>'manage_online_store','route'=>'online.index','icon'=>'globe','title'=>'Интернет-магазин','description'=>'Витрина, заказы и выдача покупок.'],
['permission'=>'view_dashboard','route'=>'recommendations.index','icon'=>'spark','title'=>'Найти следующий шаг','description'=>'Рекомендации по закупкам и остаткам.'],
['permission'=>'manage_marketing','route'=>'marketing.index','icon'=>'megaphone','title'=>'Оценить маркетинг','description'=>'Кампании, расходы и реальная прибыль.']
] as $card)@if(auth()->user()->hasPermission($card['permission']))<a class="workspace-shortcut" href="{{ route($card['route']) }}"><x-icon :name="$card['icon']"/><h2>{{ $card['title'] }}</h2><p>{{ $card['description'] }}</p><span>Открыть <x-icon name="arrow"/></span></a>@endif @endforeach</div>
@endsection
