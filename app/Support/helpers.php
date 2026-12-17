<?php

use App\Support\Money;
use Illuminate\Support\Carbon;

if (! function_exists('inr')) {
    /** Format integer paise as Indian Rupees: ₹5,00,000.00 */
    function inr(?int $paise, bool $decimals = true): string
    {
        return Money::format($paise, true, $decimals);
    }
}

if (! function_exists('inr_short')) {
    function inr_short(?int $paise): string
    {
        return Money::short($paise);
    }
}

if (! function_exists('dmy')) {
    /** DD-MM-YYYY */
    function dmy($date): string
    {
        if (! $date) {
            return '—';
        }

        return Carbon::parse($date)->format('d-m-Y');
    }
}

if (! function_exists('dmy_time')) {
    function dmy_time($date): string
    {
        if (! $date) {
            return '—';
        }

        return Carbon::parse($date)->timezone(config('app.timezone'))->format('d-m-Y h:i A');
    }
}

if (! function_exists('mask_mobile')) {
    function mask_mobile(?string $mobile): string
    {
        if (! $mobile) {
            return '—';
        }

        return str_repeat('•', max(0, strlen($mobile) - 4)).substr($mobile, -4);
    }
}

if (! function_exists('bi')) {
    /**
     * Bilingual label: returns the Hindi + English pair for a key (English source string).
     * Used on dashboard cards that must always show both languages.
     */
    function bi(string $english): array
    {
        $hi = trans($english, [], 'hi');

        return ['hi' => $hi, 'en' => $english];
    }
}
