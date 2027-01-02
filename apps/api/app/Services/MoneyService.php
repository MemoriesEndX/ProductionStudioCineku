<?php

namespace App\Services;

/**
 * Exact decimal money arithmetic backed by bcmath (scale=2, half-up rounding).
 * Never uses binary floating point for authoritative financial calculations.
 */
class MoneyService
{
    public const SCALE = 2;

    public const QTY_SCALE = 4;

    public static function norm(string|int|float $value, int $scale = self::SCALE): string
    {
        $raw = is_string($value) ? trim($value) : number_format((float) $value, $scale + 4, '.', '');
        if (! preg_match('/^-?\d+(\.\d+)?$/', $raw)) {
            throw new \InvalidArgumentException("Invalid decimal value: {$raw}");
        }

        return self::roundHalfUp($raw, $scale);
    }

    public static function add(string $a, string $b, int $scale = self::SCALE): string
    {
        return bcadd(self::norm($a, $scale), self::norm($b, $scale), $scale);
    }

    public static function sub(string $a, string $b, int $scale = self::SCALE): string
    {
        return bcsub(self::norm($a, $scale), self::norm($b, $scale), $scale);
    }

    public static function mulLine(string $qty, string $unitCost): string
    {
        $raw = bcmul(self::norm($qty, self::QTY_SCALE), self::norm($unitCost, self::SCALE), self::QTY_SCALE + self::SCALE);

        return self::roundHalfUp($raw, self::SCALE);
    }

    public static function cmp(string $a, string $b, int $scale = self::SCALE): int
    {
        return bccomp(self::norm($a, $scale), self::norm($b, $scale), $scale);
    }

    public static function pct(string $numerator, string $denominator): ?string
    {
        if (bccomp(self::norm($denominator), '0.00', self::SCALE) <= 0) {
            return null;
        }
        $raw = bcmul(bcdiv(self::norm($numerator), self::norm($denominator), 8), '100', 6);

        return self::roundHalfUp($raw, 1);
    }

    public static function roundHalfUp(string $value, int $scale): string
    {
        $negative = str_starts_with($value, '-');
        $abs = $negative ? substr($value, 1) : $value;
        [$intPart, $decPart] = array_pad(explode('.', $abs, 2), 2, '');
        $decPart = str_pad($decPart, $scale + 1, '0');
        $truncated = $intPart.'.'.substr($decPart, 0, $scale);
        $nextDigit = (int) ($decPart[$scale] ?? '0');

        if ($nextDigit >= 5) {
            $step = $scale > 0 ? '0.'.str_repeat('0', $scale - 1).'1' : '1';
            $truncated = bcadd($truncated, $step, $scale);
        } else {
            $truncated = bcadd($truncated, '0', $scale);
        }

        if ($negative && bccomp($truncated, '0', $scale) > 0) {
            return '-'.$truncated;
        }

        return $truncated;
    }
}
