<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Store extends Model
{
    use BelongsToCompany;

    protected $fillable = ['name', 'address', 'phone', 'manager_id', 'status'];
}
