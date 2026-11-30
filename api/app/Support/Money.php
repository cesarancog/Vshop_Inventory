<?php

namespace App\Support;

/** Money arithmetic is done in integer cents to avoid floating point drift. */
final class Money
{
    public static function cents(int|float|string|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    public static function percentOf(int $cents, float $percent): int
    {
        return (int) round($cents * $percent / 100);
    }
}
