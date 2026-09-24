<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Amounts written out in words, the way a receipt is expected to carry them.
 *
 * A printed receipt with "Two thousand four hundred Ghana Cedis and fifty
 * pesewas" is much harder to alter than a figure on its own, and it is what a
 * customer's bookkeeper expects to see. Wording follows the Ghanaian
 * convention: cedis and pesewas.
 */
class AmountInWords
{
    private const ONES = [
        '', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine',
        'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen',
        'seventeen', 'eighteen', 'nineteen',
    ];

    private const TENS = [
        '', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety',
    ];

    private const SCALES = ['', ' thousand', ' million', ' billion'];

    public static function cedi(float|int|string|null $amount, string $currency = 'GHS'): string
    {
        $value = round((float) $amount, 2);
        $negative = $value < 0;
        $value = abs($value);

        $whole = (int) floor($value);
        $pesewas = (int) round(($value - $whole) * 100);

        // Rounding can push the pesewas to 100; carry it rather than printing
        // "ninety-nine pesewas and one hundred".
        if ($pesewas === 100) {
            $whole += 1;
            $pesewas = 0;
        }

        $major = match (strtoupper($currency)) {
            'GHS' => ['Ghana Cedi', 'Ghana Cedis'],
            'USD' => ['US Dollar', 'US Dollars'],
            'GBP' => ['Pound Sterling', 'Pounds Sterling'],
            'EUR' => ['Euro', 'Euros'],
            default => [strtoupper($currency), strtoupper($currency)],
        };

        $unit = $whole === 1 ? $major[0] : $major[1];
        $words = self::number($whole).' '.$unit;

        if ($pesewas > 0) {
            $words .= ' and '.self::number($pesewas).' '.($pesewas === 1 ? 'pesewa' : 'pesewas');
        }

        $words = preg_replace('/\s+/', ' ', trim($words)) ?: 'zero '.$unit;

        return $negative ? 'Minus '.ucfirst($words) : ucfirst($words);
    }

    /** Whole numbers up to billions, grouped in threes. */
    private static function number(int $value): string
    {
        if ($value === 0) {
            return 'zero';
        }

        $groups = [];
        $groupIndex = 0;

        while ($value > 0) {
            $chunk = $value % 1000;
            if ($chunk > 0) {
                $groups[] = trim(self::belowThousand($chunk).self::SCALES[$groupIndex]);
            }
            $value = intdiv($value, 1000);
            $groupIndex++;
        }

        return implode(' ', array_reverse($groups));
    }

    /** 1–999, the size of one group. */
    private static function belowThousand(int $value): string
    {
        if ($value < 100) {
            return self::belowHundred($value);
        }

        $hundreds = intdiv($value, 100);
        $remainder = $value % 100;

        return self::ONES[$hundreds].' hundred'.($remainder > 0 ? ' and '.self::belowHundred($remainder) : '');
    }

    /** 1–99. */
    private static function belowHundred(int $value): string
    {
        if ($value < 20) {
            return self::ONES[$value];
        }

        $tens = intdiv($value, 10);
        $ones = $value % 10;

        return self::TENS[$tens].($ones > 0 ? '-'.self::ONES[$ones] : '');
    }
}
