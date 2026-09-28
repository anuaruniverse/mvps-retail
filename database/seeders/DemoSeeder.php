<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Demo\DemoReset;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DemoSeeder extends Seeder
{
    public const VERSION = '1.0';

    public function run(string $endsOn = '2026-09-30', bool $reset = false, int $seed = 20260401): int
    {
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $endsOn, 'Asia/Almaty');
        if ($end->toDateString() !== $endsOn || ! $end->isLastOfMonth() || $end->year < 2000 || $end->year > 2100 || $seed < 0 || $seed > 2147483647) {
            throw new InvalidArgumentException('Нужны последний день месяца YYYY-MM-DD (2000–2100) и seed 0–2147483647.');
        }
        $context = app(TenantContext::class);
        $oldTenant = $context->id();
        $oldUser = Auth::user();
        $oldNow = Carbon::getTestNow();
        $oldImmutable = CarbonImmutable::getTestNow();
        $builtAt = CarbonImmutable::now('UTC');
        try {
            return DB::transaction(function () use ($end, $reset, $seed, $builtAt) {
                $registry = DB::table('demo_instances')->where('id', 1)->lockForUpdate()->first();
                if (! $registry) {
                    throw new \LogicException('Run the demo registry migration first.');
                }
                if ($registry->company_id && ! $reset) {
                    return (int) $registry->company_id;
                }
                if ($registry->company_id) {
                    app(DemoReset::class)->deleteManagedTenant((int) $registry->company_id);
                }
                $d = new DemoContext($end->startOfMonth()->subMonths(5), $end->endOfDay(), $seed);
                $d->at($d->start);
                foreach ([DemoCompanySeeder::class, DemoUsersSeeder::class, DemoCatalogSeeder::class, DemoCustomersSeeder::class, DemoMarketingSeeder::class, DemoScenariosSeeder::class, DemoSalesSeeder::class, DemoInventorySeeder::class] as $seeder) {
                    app($seeder)->run($d);
                }
                $events = array_merge($d->events, app(DemoReturnsSeeder::class)->run($d));
                usort($events, fn ($a, $b) => ($a['date']->getTimestamp() <=> $b['date']->getTimestamp()) ?: strcmp($a['key'] ?? $a['return_key'], $b['key'] ?? $b['return_key']));
                $month = -1;
                foreach ($events as $event) {
                    $currentMonth = ($event['date']->year - $d->start->year) * 12 + $event['date']->month - $d->start->month;
                    while ($month < $currentMonth) {
                        app(DemoTransfersSeeder::class)->run($d, ++$month);
                    }
                    $d->at($event['date']);
                    isset($event['return_key']) ? app(DemoReturnsSeeder::class)->execute($d, $event) : app(DemoSalesSeeder::class)->execute($d, $event);
                }
                $d->at($end->endOfDay());
                app(AuditService::class)->record('demo_dataset_loaded', $d->company, [], ['version' => self::VERSION, 'seed' => $seed, 'from' => $d->start->toDateString(), 'to' => $end->toDateString(), 'sales' => count($d->events), 'fictional' => true]);
                DB::table('demo_instances')->where('id', 1)->update(['company_id' => $d->company->id, 'starts_on' => $d->start->toDateString(), 'ends_on' => $end->toDateString(), 'seed' => $seed, 'version' => self::VERSION, 'created_at' => $registry->created_at ?? $builtAt, 'updated_at' => $builtAt]);

                return $d->company->id;
            }, 3);
        } finally {
            Carbon::setTestNow($oldNow);
            CarbonImmutable::setTestNow($oldImmutable);
            $oldTenant === null ? $context->clear() : $context->set($oldTenant);
            $oldUser ? Auth::setUser($oldUser) : Auth::forgetUser();
        }
    }
}
