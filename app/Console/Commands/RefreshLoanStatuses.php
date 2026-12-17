<?php

namespace App\Console\Commands;

use App\Models\Loan;
use App\Models\User;
use App\Notifications\DailyCollectionReminder;
use App\Services\DashboardService;
use App\Services\LoanService;
use Illuminate\Console\Command;

class RefreshLoanStatuses extends Command
{
    protected $signature = 'loans:daily {--no-reminders}';

    protected $description = 'Mark overdue loans and create INTERNAL reminders (no SMS / WhatsApp / calls).';

    public function handle(LoanService $loans, DashboardService $dash): int
    {
        $changed = $loans->refreshAllStatuses();
        $this->info("Loan statuses refreshed ({$changed} changed).");

        if (! $this->option('no-reminders')) {
            foreach (User::where('is_active', true)->get() as $user) {
                if (! $user->can('collections.view')) {
                    continue;
                }
                $c = $dash->collections(null, $user);
                $overdueLoans = Loan::visibleTo($user)->where('status', 'overdue')->count();
                if ($c['today_pending'] > 0 || $overdueLoans > 0) {
                    $user->notify(new DailyCollectionReminder($c['today_pending'], $c['overdue_total'], $overdueLoans));
                }
            }
            $this->info('Internal reminders created.');
        }

        return self::SUCCESS;
    }
}
