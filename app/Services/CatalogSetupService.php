<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Support\Facades\DB;

class CatalogSetupService
{
    public function categories(): void
    {
        DB::transaction(function (): void {
            foreach (['Футболки', 'Рубашки', 'Поло', 'Худи', 'Свитеры', 'Куртки', 'Джинсы', 'Брюки', 'Обувь', 'Аксессуары'] as $name) {
                Category::firstOrCreate(['name' => $name], ['status' => 'active']);
            }
        });
    }
}
