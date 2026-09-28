<?php

namespace App\Demo;

use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DemoClock
{
    public static function now(Company $company): CarbonImmutable
    {
        if ($company->is_demo) {
            $end = DB::table('demo_instances')->where('id', 1)->where('company_id', $company->id)->value('ends_on');
            if ($end) {
                return CarbonImmutable::parse($end, $company->timezone)->endOfDay();
            }
        }

        return CarbonImmutable::now($company->timezone);
    }
}
