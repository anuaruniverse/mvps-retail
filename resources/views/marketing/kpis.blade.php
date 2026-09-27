<div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-7">
@foreach(['spend'=>'Расходы на маркетинг','revenue'=>'Атрибутированная выручка','unattributed_revenue'=>'Выручка без источника','marketing_profit'=>'Прибыль после рекламы'] as $field=>$label)
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">{{ $label }}</p><p class="text-2xl font-semibold">{{ App\Support\Money::format($marketing[$field]) }}</p></div>
@endforeach
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">ROAS</p><p class="text-2xl font-semibold">{{ App\Support\AnalyticsNumbers::decimal(App\Support\AnalyticsNumbers::ratio($marketing['revenue'],$marketing['spend'],100),'×') }}</p></div>
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">CAC</p><p class="text-2xl font-semibold">{{ $marketing['new_customers']>0 ? App\Support\Money::format(intdiv($marketing['spend'],$marketing['new_customers'])) : '—' }}</p></div>
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">Покупатели / новые</p><p class="text-2xl font-semibold">{{ $marketing['customers'] }} / {{ $marketing['new_customers'] }}</p></div>
<div class="bg-white border rounded-2xl p-5"><p class="text-xs text-gray-500 mb-3">Атрибутированные продажи</p><p class="text-2xl font-semibold">{{ $marketing['orders'] }}</p></div>
</div>
