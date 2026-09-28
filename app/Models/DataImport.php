<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class DataImport extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'mapping' => 'array', 'result' => 'array', 'expires_at' => 'immutable_datetime'];
    }
}
