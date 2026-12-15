<?php

namespace Tests\Unit;

use App\Services\Payments\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_minor_units_round_trip_without_float_rounding(): void
    {
        foreach (['0.01', '10.10', '999999999999.99'] as $amount) {
            $this->assertSame($amount, Money::decimal(Money::minor($amount)));
        }
        $this->expectException(InvalidArgumentException::class);
        Money::minor('10.005');
    }
}
