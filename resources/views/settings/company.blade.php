@extends('layouts.app')
@section('content')<p class="text-xs uppercase tracking-widest text-gray-500">Настройки</p><h1 class="text-3xl font-semibold mt-3 mb-8">Профиль компании</h1>
@if($errors->any())<div role="alert" class="p-4 mb-6 bg-red-50 text-red-700 rounded-xl">@foreach($errors->all() as $error)<p>{{ $error }}</p>
@endforeach
</div>
@endif

<form method="POST" action="{{ route('company.update', $company) }}" class="bg-white rounded-2xl border p-6 lg:p-8 max-w-3xl">@csrf @method('PATCH')<div class="grid sm:grid-cols-2 gap-5">
@foreach(['name'=>'Название компании','legal_name'=>'Юридическое название','bin'=>'БИН','city'=>'Город','phone'=>'Телефон','email'=>'Email'] as $key=>$label)<div><label for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $company->$key) }}" type="{{ $key === 'email' ? 'email' : 'text' }}" {{ $key === 'name' ? 'required' : '' }} {{ $company->is_demo ? 'disabled' : '' }}></div>
@endforeach
</div>
@if(!$company->is_demo)<button class="bg-[#225b42] text-white rounded-xl px-5 py-3 mt-6">Сохранить изменения</button>@else<p class="mt-6 text-amber-700">Настройки демо-компании защищены от изменений.</p>
@endif
</form>
@endsection
