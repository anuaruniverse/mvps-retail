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
        // Refresh once per request, including reused users in long-lived runtimes/tests.
        $user->load('role.permissions');
        $context->set($user->company_id);
        try {
            $company = Company::where('status', 'active')->first();
            abort_unless($company, 403, 'Компания приостановлена.');
            abort_if($company->is_demo && ! $request->isMethodSafe(), 403, 'Демо доступно только для просмотра.');

            $response = $next($request);
            if ($company->is_demo) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            return $response;
        } finally {
            $context->clear();
        }
    }
}
