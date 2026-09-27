<div x-data="{ metric:'revenue', grain:'daily' }" class="bg-white border rounded-2xl p-5 lg:p-7 mb-7">
<div class="flex flex-wrap justify-between gap-4 items-start"><div><h2 class="font-semibold text-xl">Динамика бизнеса</h2><p class="text-xs text-gray-500 mt-2">Фактические операции за выбранный период</p></div><div class="flex gap-2 text-sm"><button type="button" class="border rounded-lg px-3 py-2" :class="grain==='daily' ? 'bg-green-50 text-green-800' : ''" @click="grain='daily'">По дням</button><button type="button" class="border rounded-lg px-3 py-2" :class="grain==='monthly' ? 'bg-green-50 text-green-800' : ''" @click="grain='monthly'">По месяцам</button></div></div>
<div class="flex flex-wrap gap-2 text-sm mt-5 mb-4">@foreach(['revenue'=>'Выручка','profit'=>'Прибыль','transactions'=>'Продажи','average'=>'Средний чек'] as $key=>$label)<button type="button" class="border rounded-lg px-3 py-2" :class="metric==='{{ $key }}' ? 'bg-green-50 text-green-800' : ''" @click="metric='{{ $key }}'">{{ $label }}</button>@endforeach

</div>
@foreach(['daily'=>$daily,'monthly'=>$monthly] as $grain=>$series)
@foreach(['revenue'=>'Выручка','profit'=>'Прибыль','transactions'=>'Продажи','average'=>'Средний чек'] as $key=>$label)
@php($plot=App\Support\AnalyticsChart::plot($series,$key))
<div x-show="grain==='{{ $grain }}' && metric==='{{ $key }}'" @if($key!=='revenue' || $grain!=='daily') x-cloak @endif
>
<div class="flex flex-wrap justify-between gap-2 text-xs text-gray-500 mb-2"><span>Максимум: {{ $key==='transactions' ? $plot['max'] : App\Support\Money::format($plot['max']) }}</span><span>Минимум: {{ $key==='transactions' ? $plot['min'] : App\Support\Money::format($plot['min']) }}</span></div>
<svg viewBox="0 0 960 260" class="w-full" role="img" aria-label="{{ $label }}, {{ $grain === 'daily' ? 'по дням' : 'по месяцам' }}">
<title>{{ $label }} за {{ $period->from }} — {{ $period->to }}</title>

<line x1="65" x2="920" y1="{{ $plot['zero'] }}" y2="{{ $plot['zero'] }}" stroke="#d1d5db" stroke-dasharray="4 4"/>
<line x1="65" x2="920" y1="55" y2="55" stroke="#edf0e8"/><line x1="65" x2="920" y1="120" y2="120" stroke="#edf0e8"/><line x1="65" x2="920" y1="185" y2="185" stroke="#edf0e8"/>
<path d="{{ $plot['path'] }}" fill="none" stroke="#225b42" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
@if($plot['last'])
<circle cx="{{ $plot['last']['x'] }}" cy="{{ $plot['last']['y'] }}" r="4" fill="#225b42"><title>{{ $plot['last']['label'] }}: {{ $key==='transactions' ? $plot['last']['value'] : App\Support\Money::format($plot['last']['value']) }}</title></circle>
@endif

</svg>
<div class="flex justify-between text-xs text-gray-500"><span>{{ $series[0]['label'] }}</span><span>{{ $series[count($series)-1]['label'] }}</span></div>
</div>
@endforeach

@endforeach

<details class="mt-4"><summary class="text-sm cursor-pointer text-green-800">Числа по дням</summary><div class="overflow-x-auto max-h-80 mt-4"><table class="w-full text-sm text-left"><thead class="text-xs text-gray-500"><tr><th class="p-3">Дата</th><th class="p-3">Выручка</th><th class="p-3">Прибыль</th><th class="p-3">Продаж</th><th class="p-3">Средний чек</th></tr></thead><tbody>@foreach($daily as $day)<tr class="border-t"><td class="p-3 whitespace-nowrap">{{ $day['date'] }}</td><td class="p-3 whitespace-nowrap">{{ App\Support\Money::format($day['revenue']) }}</td><td class="p-3 whitespace-nowrap">{{ App\Support\Money::format($day['profit']) }}</td><td class="p-3">{{ $day['transactions'] }}</td><td class="p-3 whitespace-nowrap">{{ $day['average']===null ? '—' : App\Support\Money::format($day['average']) }}</td></tr>@endforeach

</tbody></table></div></details>
</div>
