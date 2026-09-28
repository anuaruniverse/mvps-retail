<?php

namespace App\Http\Controllers;

use App\Demo\DemoInsights;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DemoController extends Controller
{
    public function index()
    {
        return view('demo.entry', ['ready' => DB::table('demo_instances as d')->join('companies as c', 'c.id', '=', 'd.company_id')->where('d.id', 1)->where('c.is_demo', true)->where('c.status', 'active')->exists()]);
    }

    public function enter(Request $request)
    {
        $registry = DB::table('demo_instances')->where('id', 1)->first();
        $company = $registry?->company_id ? Company::withoutGlobalScopes()->whereKey($registry->company_id)->where('is_demo', true)->where('status', 'active')->first() : null;
        if (! $company) {
            return redirect()->route('demo.entry');
        }
        $owner = User::where('company_id', $company->id)->where('is_super_admin', false)->whereHas('role', fn ($q) => $q->where('name', 'owner'))->firstOrFail();
        $request->session()->invalidate();
        Auth::login($owner);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('demo.scenarios')->header('Cache-Control', 'private, no-store');
    }

    public function scenarios(Request $request, DemoInsights $insights)
    {
        return view('demo.scenarios', DB::transaction(fn () => $insights->read($request->user()->company)));
    }
}
