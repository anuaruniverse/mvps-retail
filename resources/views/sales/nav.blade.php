<nav class="flex flex-wrap gap-3 mb-7 text-sm"><a class="border rounded-full px-4 py-2 bg-white" href="{{ route('pos') }}">Новая продажа</a><a class="border rounded-full px-4 py-2 bg-white" href="{{ route('sales.index') }}">История продаж</a>@if(auth()->user()->hasPermission('manage_customers'))<a class="border rounded-full px-4 py-2 bg-white" href="{{ route('customers.index') }}">Клиенты</a>@endif
</nav>
@if($errors->any())<div role="alert" class="bg-red-50 text-red-800 p-4 rounded-xl mb-6"><p class="font-semibold">Проверьте данные</p><ul class="list-disc pl-5 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
</ul></div>@endif
