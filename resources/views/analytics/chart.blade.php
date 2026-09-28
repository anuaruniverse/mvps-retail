<section x-data="{ metric:'revenue', grain:'daily' }" class="report-chart surface-panel">
<div class="chart-heading"><div><p class="eyebrow">БИЗНЕС В ДИНАМИКЕ</p><h2>За цифрами — история</h2><p>Наведите на график или выберите дату ползунком.</p></div><div class="chart-segment" role="group" aria-label="Группировка графика"><button type="button" :aria-pressed="grain==='daily'" @click="grain='daily'">По дням</button><button type="button" :aria-pressed="grain==='monthly'" @click="grain='monthly'">По месяцам</button></div></div>
<div class="chart-metrics" role="group" aria-label="Показатель графика">@foreach(['revenue'=>'Выручка','profit'=>'Прибыль','transactions'=>'Продажи','average'=>'Средний чек'] as $key=>$label)<button type="button" :aria-pressed="metric==='{{ $key }}'" @click="metric='{{ $key }}'"><span class="metric-dot metric-{{ $key }}"></span>{{ $label }}</button>@endforeach</div>
@foreach(['daily'=>$daily,'monthly'=>$monthly] as $grain=>$series)
@foreach(['revenue'=>'Выручка','profit'=>'Прибыль','transactions'=>'Продажи','average'=>'Средний чек'] as $key=>$label)
@php
$plot=App\Support\AnalyticsChart::plot($series,$key);
$readout=array_map(fn($point)=>['label'=>$point['label'],'x'=>$point['x'],'y'=>$point['y'],'formatted'=>$point['value']===null?'Нет продаж':($key==='transactions'?(string)$point['value']:App\Support\Money::format($point['value']))],$plot['points']);
$chartId='chart-'.$grain.'-'.$key;
@endphp
<div class="chart-pane metric-{{ $key }}" x-show="grain==='{{ $grain }}' && metric==='{{ $key }}'" @if($key!=='revenue' || $grain!=='daily') x-cloak @endif x-data="chartReadout({{ Illuminate\Support\Js::from($readout) }})">
<div class="chart-readout"><div><span>{{ $label }} · <span x-text="point?.label"></span></span><strong x-text="point?.formatted ?? 'Нет данных'"></strong></div><div class="chart-range"><span>Шкала {{ $key==='transactions'?'· шт.':'· ₸' }}</span><span>от {{ $key==='transactions' ? $plot['min'] : App\Support\Money::format($plot['min']) }} до {{ $key==='transactions' ? $plot['max'] : App\Support\Money::format($plot['max']) }}</span></div></div>
<svg viewBox="0 0 960 270" class="chart-svg" role="img" aria-label="{{ $label }}, {{ $grain==='daily'?'по дням':'по месяцам' }}" @pointermove="inspect($event)" @click="inspect($event)">
<title>{{ $label }} за {{ $period->from }} — {{ $period->to }}. Точные значения доступны в таблице ниже.</title>
<defs><linearGradient id="{{ $chartId }}-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="currentColor" stop-opacity=".2"/><stop offset="100%" stop-color="currentColor" stop-opacity=".015"/></linearGradient></defs>
@foreach([40,90,140,190,240] as $y)<line x1="65" x2="920" y1="{{ $y }}" y2="{{ $y }}" class="chart-grid-line"/>@endforeach
<line x1="65" x2="920" y1="{{ $plot['zero'] }}" y2="{{ $plot['zero'] }}" class="chart-zero"/>
<path d="{{ $plot['area'] }}" fill="url(#{{ $chartId }}-fill)"/>
<path d="{{ $plot['path'] }}" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
<g x-show="point?.x !== null"><line :x1="point?.x" :x2="point?.x" y1="30" y2="240" stroke="currentColor" stroke-opacity=".3" stroke-dasharray="4 4"/><circle :cx="point?.x" :cy="point?.y" r="8" fill="currentColor" fill-opacity=".16"/><circle :cx="point?.x" :cy="point?.y" r="4" fill="currentColor" stroke="white" stroke-width="2"/></g>
</svg>
<label for="{{ $chartId }}-position" class="sr-only">Дата на графике: {{ $label }}, {{ $grain==='daily'?'по дням':'по месяцам' }}</label><input class="chart-slider" id="{{ $chartId }}-position" type="range" min="0" max="{{ max(0,count($readout)-1) }}" step="1" x-model.number="index" :aria-valuetext="point ? point.label + ': ' + point.formatted : 'Нет данных'">
<div class="chart-dates"><span>{{ $series[0]['label'] ?? '' }}</span><span>{{ $series[count($series)-1]['label'] ?? '' }}</span></div>
</div>
@endforeach
@endforeach
<details class="mt-4"><summary class="chart-table-toggle">Открыть таблицу с точными значениями</summary><div class="overflow-x-auto max-h-80 mt-4"><table class="w-full text-sm text-left"><thead class="text-xs text-gray-500"><tr><th class="p-3">Дата</th><th class="p-3">Выручка</th><th class="p-3">Прибыль</th><th class="p-3">Продаж</th><th class="p-3">Средний чек</th></tr></thead><tbody>@foreach($daily as $day)<tr class="border-t"><td class="p-3 whitespace-nowrap">{{ $day['date'] }}</td><td class="p-3 whitespace-nowrap">{{ App\Support\Money::format($day['revenue']) }}</td><td class="p-3 whitespace-nowrap">{{ App\Support\Money::format($day['profit']) }}</td><td class="p-3">{{ $day['transactions'] }}</td><td class="p-3 whitespace-nowrap">{{ $day['average']===null ? '—' : App\Support\Money::format($day['average']) }}</td></tr>@endforeach

</tbody></table></div></details>
</section>
