<?php

namespace App\Http\Controllers;

use App\DataTransfer\ExportBuilder;
use App\DataTransfer\ImportEngine;
use App\DataTransfer\TabularFile;
use App\DataTransfer\TransferSchema;
use App\Demo\DemoClock;
use App\Models\DataImport;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DataTransferController extends Controller
{
    public function index(Request $request)
    {
        $types = array_filter(TransferSchema::TYPES, fn ($t) => $request->user()->hasPermission($t[1]));
        $exports = array_filter(ExportBuilder::TYPES, fn ($t) => ExportBuilder::allowed($t[1]));
        abort_unless($types || $exports, 403);
        $today = DemoClock::now($request->user()->company);

        return view('data-transfer.index', ['types' => $types, 'exports' => $exports, 'history' => DataImport::whereIn('kind', array_keys($types))->latest('id')->paginate(12), 'today' => $today, 'company' => $request->user()->company]);
    }

    public function upload(Request $request, ImportEngine $engine, TabularFile $files)
    {
        $data = $request->validate(['kind' => ['required', 'string'], 'file' => ['required', 'file', 'max:2048']]);
        $engine->authorize($data['kind']);
        $payload = $files->read($request->file('file'));
        $mapping = [];
        foreach (TransferSchema::FIELDS[$data['kind']] as $field => $label) {
            $index = array_search($field, $payload['headers'], true);
            if ($index !== false) {
                $mapping[$field] = $index;
            }
        }
        $batch = DataImport::create(['kind' => $data['kind'], 'created_by' => $request->user()->id, 'filename' => mb_substr(basename($request->file('file')->getClientOriginalName()), 0, 200), 'payload' => $payload, 'mapping' => $mapping, 'expires_at' => now()->addDay()]);

        return redirect()->route('transfer.show', $batch);
    }

    public function show(DataImport $batch, ImportEngine $engine)
    {
        $engine->authorize($batch->kind);
        $expired = $batch->expires_at->isPast() && $batch->status !== 'completed';

        return response()->view('data-transfer.show', ['batch' => $batch, 'fields' => TransferSchema::FIELDS[$batch->kind], 'type' => TransferSchema::TYPES[$batch->kind], 'expired' => $expired])->header('Cache-Control', 'private, no-store');
    }

    public function validateFile(Request $request, DataImport $batch, ImportEngine $engine)
    {
        $engine->authorize($batch->kind);
        $request->validate(['mapping' => ['required', 'array']]);
        DB::transaction(function () use ($request, $batch, $engine) {
            $batch = DataImport::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            abort_if($batch->status === 'completed' || $batch->expires_at->isPast() || ! $batch->payload, 409, 'Загрузите файл заново.');
            $mapping = $engine->mapping($batch, $request->input('mapping'));
            $result = $engine->inspect($batch, $mapping);
            unset($result['items']);
            $batch->update(['mapping' => $mapping, 'result' => $result, 'status' => $result['invalid'] ? 'invalid' : 'validated']);
        });

        return redirect()->route('transfer.show', $batch);
    }

    public function confirm(Request $request, DataImport $batch, ImportEngine $engine)
    {
        $request->validate(['confirm' => ['accepted']]);
        try {
            $engine->confirm($batch);
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw ValidationException::withMessages(['import' => 'Конфликт с существующей записью. Весь импорт отменён. Проверьте уникальность SKU, штрихкодов, контактов и исходных ID.']);
            }
            throw $e;
        }

        return redirect()->route('transfer.show', $batch)->with('status', 'Импорт завершён.');
    }

    public function template(Request $request, string $kind, string $format, ImportEngine $engine, TabularFile $files)
    {
        $engine->authorize($kind);
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);

        return $this->download($files, $kind.'.'.$format, $format, array_keys(TransferSchema::FIELDS[$kind]), []);
    }

    public function export(Request $request, ExportBuilder $builder, TabularFile $files)
    {
        $data = $request->validate(['kind' => ['required', 'string'], 'format' => ['required', 'in:csv,xlsx'], 'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'], 'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $builder->authorize($data['kind']);
        $today = DemoClock::now($request->user()->company);
        $from = $data['from'] ?? $today->startOfMonth()->toDateString();
        $to = $data['to'] ?? $today->toDateString();
        if ($to > $today->toDateString() || CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > 365) {
            throw ValidationException::withMessages(['to' => 'Не более 366 дней, до текущей даты среза.']);
        }
        $output = DB::transaction(fn () => $builder->build($data['kind'], $from, $to));

        return $this->download($files, $data['kind'].'_'.$from.'_'.$to.'.'.$data['format'], $data['format'], $output['headers'], $output['rows']);
    }

    private function download(TabularFile $files, string $filename, string $format, array $headers, array $rows)
    {
        $dir = storage_path('app/private/exports');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $path = tempnam($dir, 'export-');
        try {
            $files->write($path, $format, $headers, $rows);
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }

        return response()->download($path, $filename, ['Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'])->deleteFileAfterSend(true);
    }
}
