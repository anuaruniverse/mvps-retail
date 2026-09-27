<?php

namespace App\Support;

final class AnalyticsNumbers
{
    // Signed floor magnitude at requested scale; denominator must be positive.
    public static function ratio(int $numerator, int $denominator, int $scale = 10000): ?int
    {
        if ($denominator <= 0) {
            return null;
        }
        $magnitude = abs($numerator);
        $value = IntegerMoney::add(IntegerMoney::multiply(intdiv($magnitude, $denominator), $scale), IntegerMoney::portion($scale, $magnitude % $denominator, $denominator));

        return $numerator < 0 ? -$value : $value;
    }

    public static function decimal(?int $hundredths, string $suffix = ''): string
    {
        if ($hundredths === null) {
            return '—';
        }

        return ($hundredths < 0 ? '-' : '').intdiv(abs($hundredths), 100).','.str_pad((string) (abs($hundredths) % 100), 2, '0', STR_PAD_LEFT).$suffix;
    }

    public static function change(int $current, int $previous): ?int
    {
        return $previous > 0 ? self::ratio($current - $previous, $previous) : null;
    }
}
