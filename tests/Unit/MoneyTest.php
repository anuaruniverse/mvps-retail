<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_minor_units_are_exact_and_round_trip(): void
    {
        foreach (['0' => 0, '0.01' => 1, '19999,90' => 1999990, '999999999.99' => 99999999999] as $input => $expected) {
            $this->assertSame($expected, Money::minor((string) $input));
            $this->assertSame($expected, Money::minor(Money::input($expected)));
        }
        $this->assertSame('19 999,90 ₸', Money::format(1999990));
    }

    public function test_money_rejects_precision_loss(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::minor('1.001');
    }
}
