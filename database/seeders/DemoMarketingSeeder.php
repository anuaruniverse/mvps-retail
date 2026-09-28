<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Services\MarketingSpendService;
use Illuminate\Database\Seeder;

class DemoMarketingSeeder extends Seeder
{
    public function run(DemoContext $d): void
    {
        $channels = [];
        foreach (['Instagram', 'Meta', 'TikTok', 'Google', 'Influencer', 'Kaspi', 'Organic', 'Direct'] as $name) {
            $channels[] = MarketingChannel::create(['name' => $name, 'status' => 'active']);
        }
        $names = ['Instagram — Autumn Collection', 'Influencer — City Review', 'Instagram — First Look', 'Google — Everyday Search', 'Meta — Spring', 'TikTok — Weekend', 'Kaspi — Essentials', 'Organic — Lookbook', 'Direct — Club', 'Meta — Summer', 'TikTok — New Season', 'Google — Brand Search'];
        foreach ($names as $i => $name) {
            $channel = $channels[[0, 4, 0, 3, 1, 2, 5, 6, 7, 1, 2, 3][$i]];
            $campaign = MarketingCampaign::create(['channel_id' => $channel->id, 'name' => $name, 'start_date' => $d->start->toDateString(), 'end_date' => $d->end->toDateString(), 'status' => 'active', 'utm_source' => strtolower($channel->name), 'utm_medium' => 'demo', 'utm_campaign' => 'demo-campaign-'.$i]);
            $d->campaigns[$i] = $campaign;
            $spent = [200000, 300000, 90000, 120000][$i] ?? (45000 + $i * 3000);
            app(MarketingSpendService::class)->create(['request_key' => $d->key(), 'channel_id' => $channel->id, 'campaign_id' => $campaign->id, 'spent_on' => ($i < 2 ? $d->end->startOfMonth() : $d->start->addDays($i))->toDateString(), 'amount' => (string) $spent, 'note' => 'DEMO: вымышленные рекламные расходы']);
        }
    }
}
