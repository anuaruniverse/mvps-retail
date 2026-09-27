<?php

namespace App\Support;

use OverflowException;

final class IntegerMoney
{
    public static function add(int $a, int $b): int
    {
        if (($b > 0 && $a > PHP_INT_MAX - $b) || ($b < 0 && $a < PHP_INT_MIN - $b)) {
            throw new OverflowException('Money exceeds integer range.');
        }

        return $a + $b;
    }

    public static function multiply(int $amount, int $quantity): int
    {
        if ($amount < 0 || $quantity < 0 || ($quantity && $amount > intdiv(PHP_INT_MAX, $quantity))) {
            throw new OverflowException('Money exceeds integer range.');
        }

        return $amount * $quantity;
    }

    // floor(total * part / whole), without overflowing the intermediate product.
    public static function portion(int $total, int $part, int $whole): int
    {
        if ($total < 0 || $part < 0 || $whole < 1 || $part > $whole) {
            throw new \InvalidArgumentException('Invalid allocation.');
        }
        $base = self::multiply(intdiv($total, $whole), $part);
        $n = $total % $whole;
        $q = 0;
        $r = 0;
        foreach (str_split(decbin($part)) as $bit) {
            $q *= 2;
            if ($r >= $whole - $r) {
                $r -= $whole - $r;
                $q++;
            } else {
                $r *= 2;
            }
            if ($bit === '1') {
                if ($r >= $whole - $n) {
                    $r -= $whole - $n;
                    $q++;
                } else {
                    $r += $n;
                }
            }
        }

        return self::add($base, $q);
    }

    public static function discounts(array $subtotals, int $discount): array
    {
        $sum = array_reduce($subtotals, fn ($sum, $value) => self::add($sum, $value), 0);
        if ($discount < 0 || $discount > $sum) {
            throw new \InvalidArgumentException('Discount exceeds subtotal.');
        }
        if (! $sum) {
            return array_fill(0, count($subtotals), 0);
        }
        $allocations = array_map(fn ($value) => self::portion($discount, $value, $sum), $subtotals);
        $left = $discount - array_sum($allocations);
        foreach ($allocations as $i => $value) {
            if (! $left) {
                break;
            }
            if ($value < $subtotals[$i]) {
                $allocations[$i]++;
                $left--;
            }
        }

        return $allocations;
    }
}
