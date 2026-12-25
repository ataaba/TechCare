<?php

namespace App\Domains\Support;

/** Calculs en entiers XOF, arrondi au franc le plus proche, ligne par ligne. */
class Money
{
    /** @return array{gross: int, discount: int, net: int, tax: int} */
    public static function line(int $quantityMilli, int $unitPrice, int $discountBps = 0, int $taxBps = 0): array
    {
        $gross = self::divide($quantityMilli * $unitPrice, 1000);
        $discount = self::divide($gross * $discountBps, 10000);
        $net = $gross - $discount;

        return ['gross' => $gross, 'discount' => $discount, 'net' => $net, 'tax' => self::divide($net * $taxBps, 10000)];
    }

    private static function divide(int $value, int $by): int
    {
        return intdiv($value + intdiv($by, 2), $by);
    }

    public static function format(int $amount): string
    {
        return number_format($amount, 0, ',', ' ').' FCFA';
    }
}
