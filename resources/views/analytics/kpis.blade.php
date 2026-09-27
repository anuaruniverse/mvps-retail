@php($average=$summary['transactions'] ? intdiv($summary['revenue'],$summary['transactions']) : null)
<div class="kpi-grid">
@foreach([
 ['label'=>'Выручка после возвратов','value'=>App\Support\Money::format($summary['revenue']),'icon'=>'wallet','caption'=>'Фактическая net-выручка'],
 ['label'=>'Валовая прибыль','value'=>App\Support\Money::format($summary['profit']),'icon'=>'chart','caption'=>'Выручка минус себестоимость'],
 ['label'=>'Продаж','value'=>$summary['transactions'],'icon'=>'bag','caption'=>'Завершённые покупки'],
 ['label'=>'Средний чек после возвратов','value'=>$average===null?'—':App\Support\Money::format($average),'icon'=>'arrow-up','caption'=>'На одну завершённую продажу']
] as $metric)<div class="kpi-card {{ $loop->first?'is-primary':'' }}"><div class="kpi-top"><span>{{ $metric['label'] }}</span><span class="kpi-symbol"><x-icon :name="$metric['icon']"/></span></div><p class="kpi-number">{{ $metric['value'] }}</p><p class="kpi-caption">{{ $metric['caption'] }}</p></div>@endforeach
</div>
<dl class="metrics-strip"><div><dt>Себестоимость после возвратов</dt><dd>{{ App\Support\Money::format($summary['cogs']) }}</dd></div><div><dt>Маржа</dt><dd>{{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::ratio($summary['profit'],$summary['revenue']),'%') }}</dd></div><div><dt>Стоимость склада сейчас</dt><dd>{{ App\Support\Money::format($stock['stock_value']) }}</dd></div><div><dt>Возвраты за период · {{ $summary['units_returned'] }} шт.</dt><dd>{{ App\Support\Money::format($summary['refunded']) }}</dd></div></dl>
