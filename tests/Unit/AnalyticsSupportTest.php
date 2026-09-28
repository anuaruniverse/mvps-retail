<?php

namespace Tests\Unit;

use App\Support\AnalyticsChart;
use App\Support\AnalyticsNumbers;
use App\Support\AnalyticsPeriod;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class AnalyticsSupportTest extends TestCase
{
    public function test_ratios_keep_large_integer_money_exact_and_handle_missing_bases(): void
    {
        $this->assertSame(20000, AnalyticsNumbers::ratio(8000000000000000000, 4000000000000000000, 10000));
        $this->assertSame(-3333, AnalyticsNumbers::ratio(-1, 3, 10000));
        $this->assertSame('−33,33%', str_replace('-', '−', AnalyticsNumbers::decimal(-3333, '%')));
        $this->assertNull(AnalyticsNumbers::ratio(100, 0));
        $this->assertNull(AnalyticsNumbers::change(100, 0));
        $this->assertSame(-10000, AnalyticsNumbers::change(0, 100));
    }

    public function test_empty_average_charts_and_losses_have_valid_geometry(): void
    {
        $empty = AnalyticsChart::plot([['label' => 'Day', 'average' => null]], 'average');
        $this->assertSame('', $empty['path']);
        $this->assertNull($empty['last']);
        $loss = AnalyticsChart::plot([['label' => 'Day', 'profit' => -100]], 'profit');
        $this->assertSame(-100, $loss['min']);
        $this->assertSame(0, $loss['max']);
        $this->assertStringContainsString('M', $loss['path']);
    }

    public function test_chart_keeps_gaps_and_exact_values_for_readout(): void
    {
        $series = [['label' => '01', 'average' => 9007199254740993], ['label' => '02', 'average' => null], ['label' => '03', 'average' => -50]];
        $plot = AnalyticsChart::plot($series, 'average');
        $this->assertSame(9007199254740993, $plot['points'][0]['value']);
        $this->assertNull($plot['points'][1]['x']);
        $this->assertSame(-50, $plot['points'][2]['value']);
        $this->assertSame(2, substr_count($plot['area'], ' Z'));
        $this->assertSame(2, substr_count($plot['path'], ' M '));
        $this->assertGreaterThanOrEqual(40, $plot['zero']);
        $this->assertLessThanOrEqual(240, $plot['zero']);
    }

    public function test_previous_period_has_equal_calendar_length_and_same_store(): void
    {
        $p = new AnalyticsPeriod('2026-03-01', '2026-03-31', 'Asia/Almaty', 3, CarbonImmutable::parse('2026-04-01', 'UTC'));
        $this->assertSame('2026-01-29', $p->previous()->from);
        $this->assertSame('2026-02-28', $p->previous()->to);
        $this->assertSame(31, $p->previous()->days);
        $this->assertSame(3, $p->previous()->store);
        $this->assertSame($p->asOf, $p->previous()->asOf);
    }
}
