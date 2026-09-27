<?php

namespace App\Providers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\InventoryDocument;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Warehouse;
use App\Policies\CatalogPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\InventoryPolicy;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Gate::policy(Company::class, CompanyPolicy::class);
        foreach ([Product::class, ProductVariant::class, ProductImage::class, Category::class, Brand::class] as $model) {
            Gate::policy($model, CatalogPolicy::class);
        }
        foreach ([Store::class, Warehouse::class, InventoryLocation::class, InventoryDocument::class, InventoryMovement::class] as $model) {
            Gate::policy($model, InventoryPolicy::class);
        }
        RateLimiter::for('auth', fn (Request $request) => [Limit::perMinute(10)->by($request->ip()), Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip())]);
    }
}
