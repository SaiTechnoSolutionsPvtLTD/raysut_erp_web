<?php

namespace App\Support;

class AmountInWords
{
    /**
     * Convert a monetary amount to English words for Oman Rial (OMR) and Baisa.
     *
     * @param float $amount
     * @param string $currency
     * @return string
     */
    public static function inWords(float $amount, string $currency = 'OMR'): string
    {
        $formatted = number_format(abs($amount), 3, '.', '');
        [$rialsStr, $baisaStr] = explode('.', $formatted);
        $rials = (int) $rialsStr;
        $baisa = (int) $baisaStr;

        $prefix = trim($currency) !== '' ? trim($currency) . ' ' : '';

        if ($rials === 0 && $baisa === 0) {
            return "{$prefix}Zero Only";
        }

        $rialsWords = $rials > 0 ? self::integerToWords($rials) : '';
        $baisaWords = $baisa > 0 ? self::integerToWords($baisa) : '';

        if ($rials > 0 && $baisa > 0) {
            return "{$prefix}{$rialsWords} and {$baisaWords} Baisa Only";
        }

        if ($rials > 0 && $baisa === 0) {
            return "{$prefix}{$rialsWords} Only";
        }

        return "{$prefix}{$baisaWords} Baisa Only";
    }

    /**
     * Convert an integer up to 999,999,999,999 into words.
     *
     * @param int $n
     * @return string
     */
    public static function integerToWords(int $n): string
    {
        if ($n === 0) {
            return 'Zero';
        }

        $scales = [
            1000000000 => 'Billion',
            1000000 => 'Million',
            1000 => 'Thousand',
            1 => '',
        ];

        $result = [];

        foreach ($scales as $scale => $label) {
            if ($n >= $scale) {
                $group = (int) ($n / $scale);
                $n %= $scale;
                if ($group > 0) {
                    $words = self::convertThreeDigitGroup($group);
                    if ($label !== '') {
                        $words .= ' ' . $label;
                    }
                    $result[] = $words;
                }
            }
        }

        return implode(' ', $result);
    }

    /**
     * Convert a number 1..999 into words.
     *
     * @param int $n
     * @return string
     */
    private static function convertThreeDigitGroup(int $n): string
    {
        $units = [
            1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five',
            6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten',
            11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen',
            16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen',
        ];

        $tens = [
            2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
            6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety',
        ];

        $parts = [];

        $hundreds = (int) ($n / 100);
        $rem = $n % 100;

        if ($hundreds > 0) {
            $parts[] = $units[$hundreds] . ' Hundred';
        }

        if ($rem > 0) {
            if ($rem < 20) {
                $parts[] = $units[$rem];
            } else {
                $t = (int) ($rem / 10);
                $u = $rem % 10;
                if ($u > 0) {
                    $parts[] = $tens[$t] . ' ' . $units[$u];
                } else {
                    $parts[] = $tens[$t];
                }
            }
        }

        return implode(' ', $parts);
    }
}
