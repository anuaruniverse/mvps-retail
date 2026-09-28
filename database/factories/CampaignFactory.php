<?php

namespace Database\Factories;

use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Requires an explicit TenantContext; never creates a real tenant implicitly. */
class CampaignFactory extends Factory
{
    protected $model = MarketingCampaign::class;

    public function definition(): array
    {
        return ['channel_id' => fn () => MarketingChannel::create(['name' => 'Demo channel '.fake()->unique()->uuid(), 'status' => 'active'])->id, 'name' => 'Demo campaign', 'start_date' => '2026-04-01', 'end_date' => '2026-09-30', 'status' => 'active'];
    }
}
