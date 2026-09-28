@extends('layouts.app')
@section('title','Настройки AI — MVPs Retail')
@section('content')
<div class="page-heading"><div><p class="eyebrow">BUSINESS COPILOT</p><h1>Настройки помощника</h1><p>Подключение и ежедневная сводка вашей компании.</p></div><a class="ui-button secondary" href="{{ route('ai.index') }}">К помощнику</a></div>
@if($errors->any())<div class="ui-notice" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('ai.save') }}" class="surface-panel copilot-settings">@csrf @method('PATCH')
<fieldset @disabled($company->is_demo)><legend class="sr-only">Параметры AI</legend>
<label for="ai-provider">Провайдер</label><select name="ai_provider" id="ai-provider"><option value="">Не выбран</option>@foreach($providers as $name=>$available)<option value="{{ $name }}" @selected(old('ai_provider',$company->ai_provider)===$name)>{{ ucfirst($name) }} · {{ $available ? 'настроен на сервере' : 'нужны ключ и модель' }}</option>@endforeach</select>
<p class="copilot-muted">Ключи хранятся только в .env на сервере: OPENAI_API_KEY / OPENAI_MODEL либо NVIDIA_API_KEY / NVIDIA_MODEL. Секреты не вводятся в браузере.</p>
<input type="hidden" name="ai_enabled" value="0"><label class="copilot-toggle"><input type="checkbox" name="ai_enabled" value="1" @checked(old('ai_enabled',$company->ai_enabled))><span><strong>Включить внешний AI</strong><small>Разрешаю передавать выбранному провайдеру агрегированные показатели компании без имён, контактов и исходных вопросов. До 50 запросов компании в день; возможна оплата по тарифу провайдера.</small></span></label>
<input type="hidden" name="ai_daily_brief" value="0"><label class="copilot-toggle"><input type="checkbox" name="ai_daily_brief" value="1" @checked(old('ai_daily_brief',$company->ai_daily_brief))><span><strong>Сохранять ежедневную сводку</strong><small>Один срез за вчера после 08:00 по часовому поясу компании. Работает и без AI. На сервере должен быть запущен Laravel Scheduler.</small></span></label>
<button class="ui-button">Сохранить настройки</button></fieldset></form>
@endsection
