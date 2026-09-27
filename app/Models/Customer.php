<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToCompany;

    protected $fillable = ['name', 'phone', 'email', 'birthday', 'gender', 'status', 'first_source', 'last_source', 'first_campaign', 'last_campaign'];

    protected function casts(): array
    {
        return ['birthday' => 'date'];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
