<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(TenantContext::class);
        $context->clear();
        $user = $request->user();
        abort_unless($user && $user->company_id, 403);
        $context->set($user->company_id);
        try {
            abort_unless(Company::where('status', 'active')->exists(), 403, 'Компания приостановлена.');

            return $next($request);
        } finally {
            $context->clear();
        }
    }
}
