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
        foreach ($series as $i => $point) {
            if ($point[$metric] === null) {
                $connected = false;

                continue;
            }
            $x = count($series) > 1 ? 65 + ($i / (count($series) - 1)) * 855 : 492;
            $position = round($x, 2).' '.round($y($point[$metric]), 2);
            $path .= ($connected ? ' L ' : ' M ').$position;
            $connected = true;
            $last = ['x' => $x, 'y' => $y($point[$metric]), 'value' => $point[$metric], 'label' => $point['label']];
        }

        return ['path' => $path, 'min' => $min, 'max' => $max, 'zero' => $y(0), 'last' => $last];
    }
}
