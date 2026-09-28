<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\Storefront;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;

class ResolveStorefront
{
    public function handle(Request $request, Closure $next)
    {
        $context = app(TenantContext::class);
        $context->clear();
        try {
            $shop = Storefront::withoutGlobalScopes()->where('slug', $request->route('shop'))->firstOrFail();
            $context->set($shop->company_id);
            $company = Company::where('status', 'active')->first();
            abort_unless($company, 404);
            abort_if($company->is_demo && ! $request->isMethodSafe(), 403, 'Учебная витрина доступна только для просмотра.');
            if (! $request->routeIs('shop.order')) {
                abort_unless($shop->enabled && $shop->location?->status === 'active' && $shop->location?->kind === 'store' && $shop->location?->store?->status === 'active', 404);
            }
            $request->attributes->set('storefront', $shop);
            $request->attributes->set('demo_read_only', $company->is_demo);
            // Browsing a public store never uses an administrator's company to scope data.
            $key = 'shop.'.$shop->id;
            if ($request->isMethod('GET')) {
                $touch = [];
                foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $field) {
                    $value = $request->query($field);
                    if (is_string($value) && strlen($value) <= 160 && trim($value) !== '') {
                        $touch[$field] = trim($value);
                    }
                }
                if ($touch) {
                    if (! $request->session()->has($key.'.first_touch')) {
                        $request->session()->put($key.'.first_touch', $touch);
                    }
                    $request->session()->put($key.'.last_touch', $touch);
                }
            }
            $response = $next($request);
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        } finally {
            $context->clear();
        }
    }
}
