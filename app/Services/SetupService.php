<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\ExpenseCategory;
use App\Models\LoanProduct;
use App\Models\User;
use App\Support\Permissions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Base installation: roles/permissions, chart of accounts, expense categories, office cash. No financial data. */
class SetupService
{
    public const EXPENSE_CATEGORIES = [
        'Office rent' => 'ऑफिस किराया', 'Staff salary' => 'स्टाफ वेतन', 'Fuel' => 'ईंधन', 'Travel' => 'यात्रा',
        'Stationery' => 'स्टेशनरी', 'Internet' => 'इंटरनेट', 'Legal charges' => 'कानूनी शुल्क',
        'Document charges' => 'दस्तावेज़ शुल्क', 'Maintenance' => 'रखरखाव', 'Miscellaneous' => 'विविध',
    ];

    public function __construct(private AccountingService $ledger, private ExpenseService $expenses, private CashService $cash) {}

    public function run(): void
    {
        $this->rolesAndPermissions();
        $this->ledger->ensureChart();
        foreach (self::EXPENSE_CATEGORIES as $en => $hi) {
            if (! ExpenseCategory::where('name', $en)->exists()) {
                $this->expenses->createCategory($en, $hi);
            }
        }
        if (! CashAccount::where('type', 'office')->exists()) {
            $this->cash->createAccount(['name' => 'Office Cash', 'name_hi' => 'ऑफिस कैश', 'type' => 'office']);
        }
        if (! LoanProduct::exists()) {
            LoanProduct::create(['name' => 'Monthly flat loan (sample)', 'name_hi' => 'मासिक फ्लैट लोन (नमूना)', 'interest_method' => 'flat_rate',
                'interest_rate' => '2', 'rate_period' => 'monthly', 'default_frequency' => 'monthly', 'default_duration_value' => 12,
                'default_duration_unit' => 'months', 'description' => 'Sample template. Review rates with a professional before real use.']);
            LoanProduct::create(['name' => 'Weekly collection loan (sample)', 'name_hi' => 'साप्ताहिक वसूली लोन (नमूना)', 'interest_method' => 'flat_rate',
                'interest_rate' => '2', 'rate_period' => 'monthly', 'default_frequency' => 'weekly', 'default_duration_value' => 26,
                'default_duration_unit' => 'weeks']);
            LoanProduct::create(['name' => 'Reducing EMI (sample)', 'name_hi' => 'घटती शेष EMI (नमूना)', 'interest_method' => 'reducing_emi',
                'interest_rate' => '24', 'rate_period' => 'annual', 'default_frequency' => 'monthly', 'default_duration_value' => 12,
                'default_duration_unit' => 'months']);
        }
    }

    public function rolesAndPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (array_keys(Permissions::ALL) as $p) {
            Permission::findOrCreate($p, 'web');
        }
        foreach (Permissions::ROLES as $role => $perms) {
            $r = Role::findOrCreate($role, 'web');
            $r->syncPermissions($perms === '*' ? array_keys(Permissions::ALL) : $perms);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function createUser(string $name, string $email, string $password, string $role, ?string $mobile = null): User
    {
        $u = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'mobile' => $mobile, 'locale' => 'hi', 'is_active' => true]);
        $u->assignRole($role);

        return $u;
    }
}
