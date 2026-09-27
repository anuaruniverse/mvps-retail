<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class MarketingCampaign extends Model
{
    use BelongsToCompany;

    protected $fillable = ['channel_id', 'name', 'start_date', 'end_date', 'status', 'utm_source', 'utm_medium', 'utm_campaign', 'promo_code'];

    public function channel()
    {
        return $this->belongsTo(MarketingChannel::class, 'channel_id');
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('Archive marketing records instead of deleting history.'));
    }
}
