<?php

namespace App\Providers;

use App\Contracts\SaleExport;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InventoryDocument;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\Warehouse;
use App\Policies\CatalogPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\InventoryPolicy;
use App\Policies\SalesPolicy;
use App\Services\NonFiscalSaleExport;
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
        $this->app->bind(SaleExport::class, NonFiscalSaleExport::class);
    }

    public function boot(): void
    {
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        foreach ([Sale::class, SaleReturn::class] as $model) {
            Gate::policy($model, SalesPolicy::class);
        }
        foreach ([Product::class, ProductVariant::class, ProductImage::class, Category::class, Brand::class] as $model) {
            Gate::policy($model, CatalogPolicy::class);
        }
        foreach ([Store::class, Warehouse::class, InventoryLocation::class, InventoryDocument::class, InventoryMovement::class] as $model) {
            Gate::policy($model, InventoryPolicy::class);
        }
        foreach (['ai-read' => 30, 'ai-ask' => 5, 'transfer-template' => 20, 'transfer-upload' => 10, 'transfer-export' => 10, 'transfer-validate' => 10, 'transfer-confirm' => 5] as $name => $limit) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($limit)->by((string) $request->user()?->id));
        }
        RateLimiter::for('auth', fn (Request $request) => [Limit::perMinute(10)->by($request->ip()), Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip())]);
    }
}
