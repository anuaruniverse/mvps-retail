<?php

namespace App\Support;

final class AnalyticsChart
{
    public static function plot(array $series, string $metric): array
    {
        $values = array_values(array_filter(array_column($series, $metric), fn ($value) => $value !== null));
        $min = min([0, ...$values]);
        $max = max([0, ...$values]);
        $range = max(1, (float) $max - (float) $min);
        $y = fn ($v) => 240 - (((float) $v - (float) $min) / $range) * 200;
        $path = '';
        $connected = false;
        $last = null;
        $points = [];
        $areas = [];
        $segment = [];
        $close = function () use (&$areas, &$segment, $y) {
            if ($segment) {
                $areas[] = 'M '.$segment[0]['x'].' '.$y(0).' L '.implode(' L ', array_map(fn ($p) => $p['x'].' '.$p['y'], $segment)).' L '.$segment[count($segment) - 1]['x'].' '.$y(0).' Z';
                $segment = [];
            }
        };
        foreach ($series as $i => $point) {
            if ($point[$metric] === null) {
                $connected = false;
                $close();
                $points[] = ['label' => $point['label'], 'value' => null, 'x' => null, 'y' => null];

                continue;
            }
            $x = count($series) > 1 ? 65 + ($i / (count($series) - 1)) * 855 : 492;
            $position = round($x, 2).' '.round($y($point[$metric]), 2);
            $path .= ($connected ? ' L ' : ' M ').$position;
            $connected = true;
            $last = ['x' => round($x, 2), 'y' => round($y($point[$metric]), 2), 'value' => $point[$metric], 'label' => $point['label']];
            $points[] = $last;
            $segment[] = $last;
        }

        $close();

        return ['area' => implode(' ', $areas), 'points' => $points, 'path' => $path, 'min' => $min, 'max' => $max, 'zero' => $y(0), 'last' => $last];
    }
}
