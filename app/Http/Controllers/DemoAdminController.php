<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DemoAdminController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->is_super_admin && ! Company::withoutGlobalScopes()->whereKey($request->user()->company_id)->where('is_demo', true)->exists(), 403);

        return view('admin.demo', ['demo' => DB::table('demo_instances')->where('id', 1)->first()]);
    }

    public function rebuild(Request $request, DemoSeeder $seeder)
    {
        abort_unless($request->user()->is_super_admin && ! Company::withoutGlobalScopes()->whereKey($request->user()->company_id)->where('is_demo', true)->exists(), 403);
        $data = $request->validate(['company_id' => ['nullable', 'integer'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'], 'seed' => ['required', 'integer', 'between:0,2147483647'], 'confirmation' => ['required', 'in:RESET DEMO']]);
        if (! CarbonImmutable::parse($data['ends_on'])->isLastOfMonth()) {
            throw ValidationException::withMessages(['ends_on' => 'Выберите последний день месяца.']);
        }
        DB::transaction(function () use ($data, $seeder) {
            $old = DB::table('demo_instances')->where('id', 1)->lockForUpdate()->first();
            abort_unless((int) $old->company_id === (int) ($data['company_id'] ?? 0), 409, 'Демо уже изменилось. Обновите страницу.');
            $id = $seeder->run($data['ends_on'], true, (int) $data['seed']);
            $context = app(TenantContext::class);
            $previous = $context->id();
            try {
                $context->set($id);
                app(AuditService::class)->record('demo_reset_by_admin', Company::findOrFail($id), ['company_id' => $old->company_id], ['company_id' => $id, 'ends_on' => $data['ends_on'], 'seed' => $data['seed']]);
            } finally {
                $previous === null ? $context->clear() : $context->set($previous);
            }
        });

        return redirect()->route('admin.demo')->with('status', 'Демо пересоздано. Остальные компании не изменены.');
    }
}
