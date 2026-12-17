<?php

namespace App\Support;

/**
 * Converts paise to words using the Indian numbering system (lakh / crore),
 * in English or Hindi. Used on agreements and receipts.
 */
final class AmountInWords
{
    private const EN_ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const EN_TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /** Hindi words 0–99 (each is irregular in Hindi). */
    private const HI = ['शून्य', 'एक', 'दो', 'तीन', 'चार', 'पाँच', 'छह', 'सात', 'आठ', 'नौ', 'दस',
        'ग्यारह', 'बारह', 'तेरह', 'चौदह', 'पंद्रह', 'सोलह', 'सत्रह', 'अठारह', 'उन्नीस', 'बीस',
        'इक्कीस', 'बाईस', 'तेईस', 'चौबीस', 'पच्चीस', 'छब्बीस', 'सत्ताईस', 'अट्ठाईस', 'उनतीस', 'तीस',
        'इकतीस', 'बत्तीस', 'तैंतीस', 'चौंतीस', 'पैंतीस', 'छत्तीस', 'सैंतीस', 'अड़तीस', 'उनतालीस', 'चालीस',
        'इकतालीस', 'बयालीस', 'तैंतालीस', 'चवालीस', 'पैंतालीस', 'छियालीस', 'सैंतालीस', 'अड़तालीस', 'उनचास', 'पचास',
        'इक्यावन', 'बावन', 'तिरेपन', 'चौवन', 'पचपन', 'छप्पन', 'सत्तावन', 'अट्ठावन', 'उनसठ', 'साठ',
        'इकसठ', 'बासठ', 'तिरेसठ', 'चौंसठ', 'पैंसठ', 'छियासठ', 'सड़सठ', 'अड़सठ', 'उनहत्तर', 'सत्तर',
        'इकहत्तर', 'बहत्तर', 'तिहत्तर', 'चौहत्तर', 'पचहत्तर', 'छिहत्तर', 'सतहत्तर', 'अठहत्तर', 'उनासी', 'अस्सी',
        'इक्यासी', 'बयासी', 'तिरासी', 'चौरासी', 'पचासी', 'छियासी', 'सत्तासी', 'अट्ठासी', 'नवासी', 'नब्बे',
        'इक्यानबे', 'बानबे', 'तिरानबे', 'चौरानबे', 'पंचानबे', 'छियानबे', 'सत्तानबे', 'अट्ठानबे', 'निन्यानबे'];

    public static function inr(int $paise, string $lang = 'en'): string
    {
        $rupees = intdiv(abs($paise), 100);
        $p = abs($paise) % 100;

        if ($lang === 'hi') {
            $words = $rupees === 0 ? 'शून्य' : self::hindi($rupees);
            $out = $words.' रुपये';
            if ($p > 0) {
                $out .= ' और '.self::HI[$p].' पैसे';
            }

            return $out.' मात्र';
        }

        $words = $rupees === 0 ? 'Zero' : self::english($rupees);
        $out = $words.' Rupees';
        if ($p > 0) {
            $out .= ' and '.self::englishBelow100($p).' Paise';
        }

        return $out.' Only';
    }

    private static function english(int $n): string
    {
        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$div, $label]) {
            if ($n >= $div) {
                $q = intdiv($n, $div);
                $parts[] = ($div === 10000000 ? self::english($q) : self::englishBelow100($q)).' '.$label;
                $n %= $div;
            }
        }
        if ($n > 0) {
            $parts[] = self::englishBelow100($n);
        }

        return implode(' ', $parts);
    }

    private static function englishBelow100(int $n): string
    {
        if ($n < 20) {
            return self::EN_ONES[$n];
        }

        return trim(self::EN_TENS[intdiv($n, 10)].' '.self::EN_ONES[$n % 10]);
    }

    private static function hindi(int $n): string
    {
        $parts = [];
        foreach ([[10000000, 'करोड़'], [100000, 'लाख'], [1000, 'हज़ार'], [100, 'सौ']] as [$div, $label]) {
            if ($n >= $div) {
                $q = intdiv($n, $div);
                $parts[] = ($div === 10000000 ? self::hindi($q) : self::HI[$q]).' '.$label;
                $n %= $div;
            }
        }
        if ($n > 0) {
            $parts[] = self::HI[$n];
        }

        return implode(' ', $parts);
    }
}
