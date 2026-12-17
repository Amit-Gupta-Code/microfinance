<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Key/value business settings stored in business_settings.
 * Defaults are conservative: real lending mode OFF, integrations OFF,
 * compliance limits ON.
 */
final class Settings
{
    public const DEFAULTS = [
        'business.name' => 'Apna Finance',
        'business.name_hi' => 'अपना फाइनेंस',
        'business.address' => 'Main Road, Narkatiaganj, West Champaran, Bihar 845455',
        'business.phone' => '',
        'business.registration_details' => '',
        'business.place' => 'Narkatiaganj',

        // Compliance — must be reviewed by the owner with a professional before real use.
        'compliance.real_lending_mode' => '0',
        'compliance.reviewed_by' => '',
        'compliance.max_annualized_rate' => '36',     // % p.a. simple annualized cost ceiling
        'compliance.max_principal' => '20000000',     // paise (₹2,00,000)
        'compliance.max_processing_fee_percent' => '2',
        'compliance.allow_principal_only' => '1',
        'compliance.allow_interest_only' => '1',
        'compliance.early_repayment_terms' => 'Borrower may repay early at any time. Interest is charged only as per the agreed schedule; no prepayment penalty is charged.',
        'compliance.early_repayment_terms_hi' => 'उधारकर्ता किसी भी समय जल्दी भुगतान कर सकता है। ब्याज केवल तय अनुसूची के अनुसार लिया जाएगा; जल्दी भुगतान पर कोई जुर्माना नहीं है।',
        'compliance.charges_text' => 'No penalty, late fee or hidden charge is levied. Unpaid interest is never compounded.',
        'compliance.charges_text_hi' => 'कोई जुर्माना, लेट फीस या छुपा शुल्क नहीं लिया जाता। बकाया ब्याज पर ब्याज नहीं जोड़ा जाता।',

        'loans.require_signed_agreement' => '1',
        'borrowers.document_retention_years' => '8',

        'integrations.sms_enabled' => '0',
        'integrations.whatsapp_enabled' => '0',

        'setup.completed' => '0',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();

        return $all[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function bool(string $key): bool
    {
        return (string) self::get($key) === '1';
    }

    public static function set(string $key, mixed $value): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'updated_at' => now(), 'created_at' => now()]
        );
        self::flush();
    }

    public static function all(): array
    {
        return Cache::store('array')->rememberForever('business_settings', function () {
            if (! Schema::hasTable('business_settings')) {
                return self::DEFAULTS;
            }

            return array_merge(self::DEFAULTS, DB::table('business_settings')->pluck('value', 'key')->all());
        });
    }

    public static function flush(): void
    {
        Cache::store('array')->forget('business_settings');
    }

    public static function realLendingMode(): bool
    {
        return self::bool('compliance.real_lending_mode');
    }
}
