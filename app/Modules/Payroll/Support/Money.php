<?php

namespace App\Modules\Payroll\Support;

use InvalidArgumentException;

/** Exact decimal arithmetic on strings (bcmath). Money is never a float. */
final class Money
{
    public const SCALE = 10;

    public static function of(string|int|null $value): string
    {
        $value = trim((string) ($value ?? '0'));
        if (! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException("Not a decimal number: {$value}");
        }

        return bcadd($value, '0', self::SCALE);
    }

    public static function add(string ...$values): string
    {
        return array_reduce($values, fn ($sum, $v) => bcadd($sum, $v, self::SCALE), '0');
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, self::SCALE);
    }

    public static function mul(string $a, string ...$rest): string
    {
        return array_reduce($rest, fn ($p, $v) => bcmul($p, $v, self::SCALE), $a);
    }

    public static function div(string $a, string $b): string
    {
        if (self::isZero($b)) {
            throw new InvalidArgumentException('Division by zero.');
        }

        return bcdiv($a, $b, self::SCALE);
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp($a, $b, self::SCALE);
    }

    public static function isZero(string $a): bool
    {
        return self::cmp($a, '0') === 0;
    }

    public static function min(string $a, string $b): string
    {
        return self::cmp($a, $b) <= 0 ? $a : $b;
    }

    public static function max(string $a, string $b): string
    {
        return self::cmp($a, $b) >= 0 ? $a : $b;
    }

    /** Half away from zero, to two places. */
    public static function round(string $value): string
    {
        return self::cmp($value, '0') >= 0 ? bcadd($value, '0.005', 2) : bcsub($value, '0.005', 2);
    }

    /** Rounds to a whole multiple of a step such as 0.01 or 1. */
    public static function roundTo(string $value, string $step): string
    {
        $units = self::div($value, $step);
        $whole = self::cmp($units, '0') >= 0 ? bcadd($units, '0.5', 0) : bcsub($units, '0.5', 0);

        return self::round(self::mul($whole, $step));
    }
}
