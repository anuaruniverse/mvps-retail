<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class AiBrief extends Model
{
    use BelongsToCompany;

    protected $fillable = ['brief_date', 'context', 'answer'];

    protected function casts(): array
    {
        return ['context' => 'array', 'answer' => 'array'];
    }
}
