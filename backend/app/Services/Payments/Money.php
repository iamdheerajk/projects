<?php

namespace App\Services\Payments;

use InvalidArgumentException;

final class Money
{
    public static function minor(string $amount): int
    {
        if (! preg_match('/\A\d{1,12}(?:\.\d{1,2})?\z/', $amount)) {
            throw new InvalidArgumentException('Expected an exact decimal amount.');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function decimal(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
