@extends('layouts.base')
@section('body')
@php
$demoRegistry=auth()->user()->company->is_demo ? Illuminate\Support\Facades\DB::table('demo_instances')->where('company_id',auth()->user()->company_id)->first() : null;
$canTransfer=collect(App\DataTransfer\TransferSchema::TYPES)->contains(fn($type)=>auth()->user()->hasPermission($type[1])) || auth()->user()->hasPermission('view_dashboard');
$nav = [
 ['label'=>'Управлять бизнесом','items'=>[
 ['route'=>'ai.index','active'=>'ai.*','label'=>'ИИ-помощник','icon'=>'spark','permission'=>'view_dashboard'],
 ['route'=>'dashboard','active'=>'dashboard','label'=>'Обзор бизнеса','icon'=>'chart','permission'=>'view_dashboard'],
 ['route'=>'recommendations.index','active'=>'recommendations.*','label'=>'План действий','icon'=>'arrow-up','permission'=>'view_dashboard'],
 ]],
 ['label'=>'Ежедневная работа','items'=>[
 ['route'=>'pos','active'=>['pos','sales.*'],'label'=>'Продажи и касса','icon'=>'bag','permission'=>'manage_sales'],
 ['route'=>'online.index','active'=>'online.*','label'=>'Онлайн-заказы','icon'=>'globe','permission'=>'manage_online_store'],
 ['route'=>'products.index','active'=>['products.*','variants.*','taxonomy.*'],'label'=>'Каталог товаров','icon'=>'box','permission'=>'manage_products'],
 ['route'=>'inventory.index','active'=>['inventory.*','locations.*','stock-documents.*'],'label'=>'Склад и остатки','icon'=>'stock','permission'=>'manage_inventory'],
 ['route'=>'customers.index','active'=>'customers.*','label'=>'Клиенты','icon'=>'users','permission'=>'manage_customers'],
 ]],
 ['label'=>'Анализ и рост','items'=>[
 ['route'=>'analytics.products','active'=>'analytics.*','label'=>'Отчёты','icon'=>'chart','permission'=>'view_dashboard'],
 ['route'=>'marketing.index','active'=>'marketing.*','label'=>'Маркетинг','icon'=>'megaphone','permission'=>'manage_marketing'],
 ]],
 ['label'=>'Компания и данные','items'=>[
 ['route'=>'workspace','active'=>'workspace','label'=>'Все инструменты','icon'=>'grid','permission'=>null],
 ...($canTransfer ? [['route'=>'transfer.index','active'=>'transfer.*','label'=>'Импорт и экспорт','icon'=>'arrow','permission'=>null]] : []),
 ]],
];
$currentSection=request()->routeIs('demo.scenarios')?'Сценарии демо':'Рабочее пространство';
foreach($nav as $group) foreach($group['items'] as $item) if(request()->routeIs(...(array)$item['active'])) $currentSection=$item['label'];
@endphp
<div class="workspace-shell" x-data="{ menu: false, closeMenu() { this.menu=false; if(window.innerWidth<1024) this.$nextTick(() => this.$refs.menuButton.focus()); } }" @keydown.escape.window="if(menu) closeMenu()" @resize.window="menu=false">
<a href="#main-content" class="skip-link">Перейти к содержимому</a>
<button x-cloak x-show="menu" class="sidebar-scrim" @click="closeMenu()" aria-label="Закрыть меню"></button>
<aside id="sidebar" class="workspace-sidebar" :class="{ 'is-open': menu }">
<button x-ref="menuClose" class="sidebar-close icon-button" @click="closeMenu()" aria-label="Закрыть меню"><x-icon name="close"/></button>
<a class="brand-lockup" href="{{ route(auth()->user()->hasPermission('view_dashboard') ? 'ai.index' : 'workspace') }}"><span class="brand-symbol">m<span>↗</span></span><span>mvps<span class="brand-dot">.</span><small>RETAIL OS</small></span></a>
<div class="company-switch"><span class="company-avatar">{{ mb_substr(auth()->user()->company->name,0,1) }}</span><div><span class="eyebrow">Ваша компания</span><strong>{{ auth()->user()->company->name }}</strong></div>@if(auth()->user()->company->is_demo)<span class="nav-tag">DEMO</span>@endif</div>
<nav aria-label="Основное меню" class="workspace-nav">
@if($demoRegistry)<a class="nav-link {{ request()->routeIs('demo.scenarios')?'is-active':'' }}" href="{{ route('demo.scenarios') }}"><x-icon name="spark"/><span>Сценарии демо</span></a>@endif
@foreach($nav as $group)
@if(collect($group['items'])->contains(fn($item)=>!$item['permission'] || auth()->user()->hasPermission($item['permission'])))
<p class="nav-group-label">{{ $group['label'] }}</p>
@foreach($group['items'] as $item)
@if(!$item['permission'] || auth()->user()->hasPermission($item['permission']))
<a class="nav-link {{ $item['route']==='ai.index' ? 'nav-copilot' : '' }} {{ request()->routeIs(...(array)$item['active'])?'is-active':'' }}" href="{{ route($item['route']) }}" @if(request()->routeIs(...(array)$item['active'])) aria-current="page" @endif><x-icon :name="$item['icon']"/><span>{{ $item['label'] }}</span>@if($item['route']==='ai.index')<span class="nav-new">AI</span>@endif</a>
@endif
@endforeach
@endif
@endforeach
</nav>
<div class="sidebar-bottom">@if(auth()->user()->hasPermission('manage_settings'))<a class="nav-link {{ request()->routeIs('company.*')?'is-active':'' }}" href="{{ route('company.edit',auth()->user()->company_id) }}"><x-icon name="settings"/><span>Настройки</span></a>@endif
<div class="sidebar-note"><span class="status-dot"></span> Весь магазин. Одна система.</div></div>
</aside>
<div class="workspace-body" :inert="menu && window.innerWidth < 1024">
<header class="workspace-header"><div class="header-location"><button class="icon-button mobile-menu" x-ref="menuButton" @click="menu=true; $nextTick(() => $refs.menuClose.focus())" :aria-expanded="menu" aria-controls="sidebar" aria-label="Меню"><x-icon name="menu"/></button><span class="header-app-name">Рабочее пространство</span><span class="header-divider">/</span><strong>{{ $currentSection }}</strong></div><div class="header-account">@if(auth()->user()->hasPermission('view_dashboard'))<a class="header-assistant" href="{{ route('ai.index') }}" aria-label="Спросить ИИ-помощника"><x-icon name="spark"/><span>Спросить помощника</span></a>@endif<span class="header-date">@if($demoRegistry)Срез: {{ App\Demo\DemoClock::now(auth()->user()->company)->translatedFormat('d F, Y') }}@else{{ now(auth()->user()->company->timezone)->translatedFormat('d F, Y') }}@endif</span><span class="user-avatar" title="{{ auth()->user()->name }}">{{ mb_substr(auth()->user()->name,0,1) }}</span><form method="POST" action="{{ route('logout') }}">@csrf<button class="icon-button" aria-label="Выйти" title="Выйти"><x-icon name="logout"/></button></form></div></header>
<main id="main-content" class="workspace-main" tabindex="-1">@if(session('status'))<div role="status" class="ui-notice success"><x-icon name="check"/><p>{{ session('status') }}</p></div>@endif @if(auth()->user()->company->is_demo)<div class="demo-banner"><strong>DEMO · Только просмотр</strong><span>Все операции и покупатели вымышлены.@if($demoRegistry) История {{ $demoRegistry->starts_on }} — {{ $demoRegistry->ends_on }}. Расчёты на конец этого периода.@endif</span>@if($demoRegistry)<a href="{{ route('demo.scenarios') }}">Сценарии A–J →</a>@endif</div>@endif @yield('content')</main>
<footer class="workspace-footer"><span>MVPs Retail</span><span>Данные, которые помогают действовать.</span></footer>
</div></div>
@endsection
