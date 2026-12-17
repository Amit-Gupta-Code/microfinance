<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Borrower;
use App\Models\Expense;
use App\Models\Loan;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\DashboardService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function demo_install_builds_the_specified_portfolio_with_a_balanced_ledger(): void
    {
        $this->assertSame(0, Artisan::call('app:install', ['--demo' => true, '--no-interaction' => true]));

        $this->assertSame(5, User::count());
        $this->assertSame(1, User::role('owner')->count());
        $this->assertSame(2, User::role('partner')->count());
        $this->assertSame(2, User::role('staff')->count());
        $this->assertSame(25, Borrower::where('is_demo', true)->count());

        $this->assertSame(5, Loan::where('status', 'completed')->count());
        $this->assertSame(15, Loan::whereIn('status', Loan::RUNNING)->count());
        $this->assertSame(3, Loan::where('status', 'overdue')->count());
        $this->assertSame(20, Agreement::where('status', 'signed')->count());
        $this->assertSame(1, Expense::where('status', 'pending')->count());

        $integrity = app(AccountingService::class)->integrityReport();
        $this->assertSame(0, $integrity['unbalanced_entries']);
        $this->assertTrue($integrity['trial_balance_balanced']);

        $p = app(DashboardService::class)->position();
        $this->assertSame(500000_00, $p['starting_capital']);
        $this->assertGreaterThan(0, $p['realized_net_profit']);
        $this->assertSame($p['available_cash'] + $p['outstanding_principal'], $p['book_value']);
    }

    #[Test]
    public function demo_data_is_refused_when_the_database_already_has_records(): void
    {
        $this->setUpBusiness();
        $usersBefore = User::count();

        $this->assertSame(1, Artisan::call('app:install', ['--demo' => true, '--no-interaction' => true]));
        $this->assertSame(0, Borrower::count());
        $this->assertSame($usersBefore, User::count());
    }

    #[Test]
    public function seeder_refuses_to_run_on_a_database_with_financial_records(): void
    {
        $this->setUpBusiness();
        $this->borrower();

        $this->expectException(\RuntimeException::class);
        (new DemoSeeder)->run();
    }
}
