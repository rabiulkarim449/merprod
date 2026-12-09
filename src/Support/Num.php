<?php

namespace ME\MerchandisingSfl\Support;

/** Number display helpers for views. */
class Num
{
    /**
     * A price with up to $decimals decimals and no trailing zeros:
     * 150.0000 → "150", 3.5000 → "3.50", 2.1250 → "2.125", 1500 → "1,500".
     * A fraction always keeps at least 2 digits so money still reads as money.
     */
    public static function price($value, int $decimals = 4): string
    {
        $text = number_format((float) $value, $decimals);
        if (! str_contains($text, '.')) {
            return $text;
        }
        [$whole, $fraction] = explode('.', $text);
        $fraction = rtrim($fraction, '0');

        return $fraction === '' ? $whole : $whole . '.' . str_pad($fraction, 2, '0');
    }

    /** Same, for a form input value (no thousand separators); null stays null. */
    public static function input($value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
    }
}
