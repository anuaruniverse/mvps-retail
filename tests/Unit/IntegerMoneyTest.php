<?php

namespace Tests\Unit;

use App\Support\IntegerMoney;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class IntegerMoneyTest extends TestCase
{
    public function test_allocation_remains_exact_even_when_intermediate_product_would_overflow(): void
    {
        $this->assertSame(PHP_INT_MAX, IntegerMoney::portion(PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX));
        $this->assertSame(4611686018427387903, IntegerMoney::portion(PHP_INT_MAX, 1, 2));
        $this->assertSame(33333333333333333, IntegerMoney::portion(100000000000000000, 1, 3));
        for ($total = 0; $total < 50; $total++) {
            for ($part = 0; $part <= 13; $part++) {
                $this->assertSame(intdiv($total * $part, 13), IntegerMoney::portion($total, $part, 13));
            }
        }
    }

    public function test_discount_allocation_sums_to_discount_and_never_exceeds_a_line(): void
    {
        foreach ([[1, 1, 1], [0, 1, 0, 3], [11111111111111111, 77777777777777777]] as $lines) {
            foreach ([0, 1, 2, array_sum($lines)] as $discount) {
                $allocated = IntegerMoney::discounts($lines, $discount);
                $this->assertSame($discount, array_sum($allocated));
                foreach ($allocated as $i => $amount) {
                    $this->assertGreaterThanOrEqual(0, $amount);
                    $this->assertLessThanOrEqual($lines[$i], $amount);
                }
            }
        }
        $this->assertSame('-0,01 ₸', Money::format(-1));
        $this->assertSame('-1 234,56 ₸', Money::format(-123456));
    }

    public function test_overflow_is_rejected_instead_of_converting_to_float(): void
    {
        $this->expectException(\OverflowException::class);
        IntegerMoney::multiply(PHP_INT_MAX,2);
    }
}
