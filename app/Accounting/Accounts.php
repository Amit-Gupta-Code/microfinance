<?php

namespace App\Accounting;

use App\Models\ChartOfAccount;

/**
 * System chart-of-accounts codes. Sub-accounts (each cash account, each partner's capital
 * and profit account, each expense category) are created beneath the group accounts.
 */
final class Accounts
{
    public const ASSETS = '1000';

    public const CASH_GROUP = '1100';

    public const LOAN_RECEIVABLE = '1200';

    public const OTHER_ASSETS = '1900';

    public const LIABILITIES = '2000';

    public const EQUITY = '3000';

    public const CAPITAL_GROUP = '3100';

    public const PROFIT_GROUP = '3200';

    public const PROFIT_APPROPRIATION = '3900';

    public const INCOME = '4000';

    public const INTEREST_INCOME = '4100';

    public const FEE_INCOME = '4200';

    public const OTHER_INCOME = '4300';

    public const EXPENSES = '5000';

    public const OPERATING_EXPENSES = '5100';

    public const CASH_SHORTAGE = '5800';

    public const CREDIT_LOSS = '5900';

    /** code => [name, name_hi, type, subtype, normal, parent] */
    public const SYSTEM = [
        self::ASSETS => ['Assets', 'संपत्ति', 'asset', 'group', 'debit', null],
        self::CASH_GROUP => ['Cash & Bank (recorded)', 'नकद और बैंक', 'asset', 'group', 'debit', self::ASSETS],
        self::LOAN_RECEIVABLE => ['Loan Principal Receivable', 'ऋण मूलधन प्राप्य', 'asset', 'loan_receivable', 'debit', self::ASSETS],
        self::OTHER_ASSETS => ['Other Recognized Assets', 'अन्य संपत्ति', 'asset', 'other_asset', 'debit', self::ASSETS],
        self::LIABILITIES => ['Liabilities', 'देनदारियाँ', 'liability', 'liability', 'credit', null],
        self::EQUITY => ['Equity', 'पूंजी खाता', 'equity', 'group', 'credit', null],
        self::CAPITAL_GROUP => ['Partner Capital', 'साझेदार पूंजी', 'equity', 'group', 'credit', self::EQUITY],
        self::PROFIT_GROUP => ['Partner Profit Accounts', 'साझेदार लाभ खाते', 'equity', 'group', 'credit', self::EQUITY],
        self::PROFIT_APPROPRIATION => ['Profit Distributed to Partners', 'साझेदारों को बांटा गया लाभ', 'equity', 'profit_appropriation', 'debit', self::EQUITY],
        self::INCOME => ['Income', 'आय', 'income', 'group', 'credit', null],
        self::INTEREST_INCOME => ['Interest Income (collected)', 'प्राप्त ब्याज', 'income', 'interest_income', 'credit', self::INCOME],
        self::FEE_INCOME => ['Processing Fee Income', 'प्रोसेसिंग शुल्क आय', 'income', 'fee_income', 'credit', self::INCOME],
        self::OTHER_INCOME => ['Other Income (cash excess etc.)', 'अन्य आय', 'income', 'other_income', 'credit', self::INCOME],
        self::EXPENSES => ['Expenses', 'खर्च', 'expense', 'group', 'debit', null],
        self::OPERATING_EXPENSES => ['Operating Expenses', 'व्यवसाय खर्च', 'expense', 'group', 'debit', self::EXPENSES],
        self::CASH_SHORTAGE => ['Cash Shortage', 'नकद कमी', 'expense', 'cash_shortage', 'debit', self::EXPENSES],
        self::CREDIT_LOSS => ['Credit Losses (write-offs & waivers)', 'डूबा कर्ज़ / माफ़ी', 'expense', 'credit_loss', 'debit', self::EXPENSES],
    ];

    private static array $cache = [];

    public static function id(string $code): int
    {
        if (! isset(self::$cache[$code])) {
            self::$cache[$code] = (int) ChartOfAccount::where('code', $code)->value('id')
                ?: throw new \RuntimeException("Chart of accounts not initialised (missing {$code}). Run the setup seeder.");
        }

        return self::$cache[$code];
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
