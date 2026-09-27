<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class MarketingSpend extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    public function campaign()
    {
        return $this->belongsTo(MarketingCampaign::class, 'campaign_id');
    }

    public function channel()
    {
        return $this->belongsTo(MarketingChannel::class, 'channel_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Marketing history is immutable.'));
        static::deleting(fn () => throw new \LogicException('Marketing history must be retained.'));
    }
}
