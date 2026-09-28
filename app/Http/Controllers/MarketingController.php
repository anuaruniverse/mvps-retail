<?php

namespace App\Http\Controllers;

use App\Demo\DemoClock;
use App\Http\Requests\MarketingPeriodRequest;
use App\Http\Requests\MarketingWriteRequest;
use App\Models\AuditLog;
use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\MarketingSpend;
use App\Models\Sale;
use App\Services\AuditService;
use App\Services\MarketingAnalyticsService;
use App\Services\MarketingAttributionService;
use App\Services\MarketingSpendService;
use App\Support\AnalyticsPeriod;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MarketingController extends Controller
{
    private function model(string $kind)
    {
        return $kind === 'channels' ? MarketingChannel::query() : MarketingCampaign::with('channel');
    }

    public function index(MarketingPeriodRequest $request, MarketingAnalyticsService $analytics)
    {
        $today = DemoClock::now($request->user()->company);
        $p = new AnalyticsPeriod($request->validated('from') ?? $today->subDays(29)->toDateString(), $request->validated('to') ?? $today->toDateString(), $today->timezoneName, null, $today->utc());
        $data = DB::transaction(fn () => ['hasSampleData' => AuditLog::where('action', 'sample_data_loaded')->exists(), 'period' => $p, 'summary' => $analytics->summary($p), 'campaigns' => $analytics->report($p, 'campaigns')->orderByDesc('revenue')->orderBy('marketing_campaigns.id')->paginate(30)->withQueryString(), 'channels' => $analytics->report($p, 'channels')->orderByDesc('revenue')->limit(100)->get()]);

        return view('marketing.index', $data);
    }

    public function records(Request $request, string $kind)
    {
        return view('marketing.records', ['kind' => $kind, 'rows' => $this->model($kind)->orderBy('name')->paginate(30), 'channels' => MarketingChannel::orderBy('name')->limit(200)->get(), 'record' => null]);
    }

    public function edit(Request $request, string $kind, int $record)
    {
        $row = $this->model($kind)->findOrFail($record);
        $channels = MarketingChannel::orderBy('name')->limit(200)->get();
        if ($kind === 'campaigns') {
            $channels = $channels->merge(MarketingChannel::whereKey($row->channel_id)->get());
        }

        return view('marketing.edit', ['kind' => $kind, 'record' => $row, 'channels' => $channels]);
    }

    public function save(MarketingWriteRequest $request, string $kind, ?int $record = null)
    {
        DB::transaction(function () use ($request, $kind, $record) {
            $model = $record ? $this->model($kind)->whereKey($record)->lockForUpdate()->firstOrFail() : ($kind === 'channels' ? new MarketingChannel : new MarketingCampaign);
            if ($kind === 'campaigns' && $model->exists && $model->channel_id !== (int) $request->validated('channel_id')) {
                throw ValidationException::withMessages(['channel_id' => 'Для другого канала создайте новую кампанию: история должна сохранять исходный канал.']);
            }
            $before = $model->getAttributes();
            $model->fill($request->validated());
            $model->save();
            app(AuditService::class)->record('marketing_record_saved', $model, $before, $model->getAttributes());
        });

        return redirect()->route('marketing.records', ['kind' => $kind])->with('status', 'Сохранено.');
    }

    public function defaults(Request $request)
    {
        abort_if($request->user()->company->is_demo, 403);
        DB::transaction(function () {
            foreach (['Instagram', 'Meta', 'TikTok', 'Google', 'Influencer', 'Kaspi', 'Organic', 'Direct', 'Other'] as $name) {
                $channel = MarketingChannel::firstOrCreate(['name' => $name], ['status' => 'active']);
                if ($channel->wasRecentlyCreated) {
                    app(AuditService::class)->record('marketing_channel_created', $channel, [], $channel->getAttributes());
                }
            }
        });

        return back()->with('status', 'Стандартные каналы добавлены.');
    }

    public function spends(Request $request)
    {
        return view('marketing.spends', ['rows' => MarketingSpend::with(['channel', 'campaign'])->orderByDesc('spent_on')->orderByDesc('id')->paginate(30), 'channels' => MarketingChannel::orderBy('name')->limit(200)->get(), 'campaigns' => MarketingCampaign::orderBy('name')->limit(200)->get(), 'requestKey' => is_string($request->old('request_key')) && Str::isUuid($request->old('request_key')) ? $request->old('request_key') : Str::uuid()->toString()]);
    }

    public function spendStore(MarketingWriteRequest $request, MarketingSpendService $spends)
    {
        $spends->create($request->validated());

        return back()->with('status', 'Расход сохранён.');
    }

    public function attributionStore(MarketingWriteRequest $request, MarketingAttributionService $attribution)
    {
        $attribution->confirmHistorical(Sale::findOrFail($request->validated('sale_id')), (int) $request->validated('campaign_id'));

        return back()->with('status', 'Источник исторической продажи подтверждён.');
    }

    public function import(Request $request, MarketingSpendService $spends)
    {
        abort_if($request->user()->company->is_demo, 403);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024']]);
        $file = $request->file('file');
        $hash = hash_file('sha256', $file->getRealPath());
        $handle = fopen($file->getRealPath(), 'r');
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if ($header) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            }
            if ($header !== ['spent_on', 'channel_id', 'campaign_id', 'amount', 'note']) {
                throw ValidationException::withMessages(['file' => 'Неверный заголовок CSV. Ожидается spent_on,channel_id,campaign_id,amount,note.']);
            }
            $rows = [];
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }
                if (count($row) !== 5 || count($rows) >= 1000) {
                    throw ValidationException::withMessages(['file' => 'CSV: неверное число столбцов или больше 1000 строк.']);
                }
                $rows[] = array_combine($header, $row);
            }
            if (! $rows) {
                throw ValidationException::withMessages(['file' => 'CSV не содержит расходов.']);
            }
        } finally {
            fclose($handle);
        }
        $tenant = app(TenantContext::class)->id();
        $rules = ['spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now($request->user()->company->timezone)->toDateString()], 'channel_id' => ['required', 'integer', Rule::exists('marketing_channels', 'id')->where('company_id', $tenant)], 'campaign_id' => ['nullable', 'integer', Rule::exists('marketing_campaigns', 'id')->where('company_id', $tenant)], 'amount' => ['required', 'regex:/^\d{1,9}(?:[.,]\d{1,2})?$/D'], 'note' => ['nullable', 'string', 'max:500']];
        DB::transaction(function () use ($rows, $rules, $hash, $spends) {
            foreach ($rows as $index => $row) {
                $row['campaign_id'] = $row['campaign_id'] === '' ? null : $row['campaign_id'];
                $validator = Validator::make($row, $rules);
                if ($validator->fails()) {
                    throw ValidationException::withMessages(['file' => 'Строка '.($index + 2).': '.implode(' ', $validator->errors()->all())]);
                }
                $key = hash('sha256', $hash.':'.$index);
                $row['request_key'] = substr($key, 0, 8).'-'.substr($key, 8, 4).'-4'.substr($key, 13, 3).'-a'.substr($key, 17, 3).'-'.substr($key, 20, 12);
                $spends->create($row);
            }
        });

        return back()->with('status', 'CSV загружен. Повторные строки того же файла пропущены.');
    }
}
