<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Decimal-safe helpers. Money is never a float in calculations. */
class Money
{
    public static function d(mixed $v): BigDecimal
    {
        if ($v instanceof BigDecimal) {
            return $v;
        }
        $s = trim((string) $v);
        $s = str_replace(',', '', $s);

        return BigDecimal::of($s === '' ? '0' : $s);
    }

    public static function dOrNull(mixed $v): ?BigDecimal
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            return self::d($v);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Round half up to 2 decimals for display or storage. */
    public static function r2(BigDecimal $v): BigDecimal
    {
        return $v->toScale(2, RoundingMode::HalfUp);
    }

    /** Round up to 2 decimals (used for minimum prices so profit is never short). */
    public static function ceil2(BigDecimal $v): BigDecimal
    {
        return $v->toScale(2, RoundingMode::Up);
    }

    public static function fmt(mixed $v, int $scale = 2): string
    {
        if ($v === null || $v === '') {
            return '-';
        }

        return number_format((float) (string) self::d($v)->toScale($scale, RoundingMode::HalfUp), $scale);
    }
}
