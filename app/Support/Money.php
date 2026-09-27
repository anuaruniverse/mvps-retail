<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    public static function minor(string $value): int
    {
        $value = str_replace(',', '.', trim($value));
        if (! preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D', $value)) {
            throw new InvalidArgumentException('Invalid money value.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    public static function input(?int $minor): string
    {
        return $minor === null ? '' : intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function format(int $minor): string
    {
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', (string) abs(intdiv($minor, 100)));

        return ($minor < 0 ? '-' : '').$whole.($minor % 100 ? ','.str_pad((string) abs($minor % 100), 2, '0', STR_PAD_LEFT) : '').' ₸';
    }
}
