<?php

namespace App\Services\Results;

class ExactArithmetic
{
    public static function available(): void
    {
        if (! extension_loaded('bcmath')) {
            throw new \RuntimeException('BCMath is required for exact result arithmetic.');
        }
    }

    public static function scaled(string $value, int $scale): string
    {
        $value = str_pad($value, $scale + 1, '0', STR_PAD_LEFT);

        return substr($value, 0, -$scale).'.'.substr($value, -$scale);
    }

    public static function display(string $numerator, string $denominator, int $places = 2): string
    {
        if (bccomp($denominator, '0', 0) <= 0) {
            throw new \InvalidArgumentException('Positive denominator required.');
        }
        $whole = bcdiv($numerator, $denominator, 0);
        $remainder = bcmod($numerator, $denominator, 0);
        if (bccomp(bcmul($remainder, '2', 0), $denominator, 0) >= 0) {
            $whole = bcadd($whole, '1', 0);
        }

        return self::scaled($whole, $places);
    }

    public static function ratioCompare(string $an, string $ad, string $bn, string $bd): int
    {
        return bccomp(bcmul($an, $bd, 0), bcmul($bn, $ad, 0), 0);
    }

    public static function canonical(mixed $value): string
    {
        return json_encode(self::ordered($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function ordered(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $child) {
            $value[$key] = self::ordered($child);
        }

        return $value;
    }
}
