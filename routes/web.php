<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AgreementController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BorrowerController;
use App\Http\Controllers\BorrowerDocumentController;
use App\Http\Controllers\CapitalController;
use App\Http\Controllers\CashAccountController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OverdueController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RepaymentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\TransactionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::post('/locale/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, ['hi', 'en'], true), 404);
    $request->session()->put('locale', $locale);
    $request->user()?->forceFill(['locale' => $locale])->save();

    return back();
})->name('locale');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard.view')->name('dashboard');
    Route::get('/search', SearchController::class)->name('search');

    // ---- Borrowers
    Route::middleware('permission:borrowers.view')->group(function () {
        Route::get('/borrowers', [BorrowerController::class, 'index'])->name('borrowers.index');
        Route::get('/borrowers/create', [BorrowerController::class, 'create'])->middleware('permission:borrowers.create')->name('borrowers.create');
        Route::get('/borrowers/{borrower}', [BorrowerController::class, 'show'])->name('borrowers.show');
        Route::get('/borrowers/{borrower}/edit', [BorrowerController::class, 'edit'])->middleware('permission:borrowers.edit')->name('borrowers.edit');
        Route::put('/borrowers/{borrower}', [BorrowerController::class, 'update'])->middleware('permission:borrowers.edit')->name('borrowers.update');
        Route::delete('/borrowers/{borrower}', [BorrowerController::class, 'destroy'])->middleware('permission:borrowers.edit')->name('borrowers.destroy');
        Route::get('/borrowers/{borrower}/photo', [BorrowerController::class, 'photo'])->name('borrowers.photo');
        Route::post('/borrowers/{borrower}/photo', [BorrowerController::class, 'updatePhoto'])->middleware('permission:borrowers.edit')->name('borrowers.photo.update');
        Route::post('/borrowers/{borrower}/notes', [BorrowerController::class, 'addNote'])->name('borrowers.notes.store');
        Route::post('/borrowers/{borrower}/guarantors', [BorrowerController::class, 'addGuarantor'])->middleware('permission:borrowers.edit')->name('borrowers.guarantors.store');
        Route::post('/borrowers/{borrower}/consents', [BorrowerController::class, 'addConsent'])->middleware('permission:borrowers.edit')->name('borrowers.consents.store');

        Route::post('/borrowers/{borrower}/documents', [BorrowerDocumentController::class, 'store'])->middleware('permission:documents.upload')->name('documents.store');
        Route::get('/documents/{document}', [BorrowerDocumentController::class, 'show'])->middleware('permission:documents.view')->name('documents.show');
        Route::patch('/documents/{document}/verify', [BorrowerDocumentController::class, 'verify'])->middleware('permission:documents.upload')->name('documents.verify');
        Route::delete('/documents/{document}', [BorrowerDocumentController::class, 'destroy'])->middleware('permission:documents.upload')->name('documents.destroy');
    });

    // ---- Loans
    Route::middleware('permission:loans.view')->group(function () {
        Route::get('/loans', [LoanController::class, 'index'])->name('loans.index');
        Route::get('/loans/create', [LoanController::class, 'create'])->middleware('permission:loans.create')->name('loans.create');
        Route::get('/loans/{loan}', [LoanController::class, 'show'])->name('loans.show');
        Route::get('/loans/{loan}/edit', [LoanController::class, 'edit'])->middleware('permission:loans.create')->name('loans.edit');
        Route::get('/loans/{loan}/schedule/print', [LoanController::class, 'printSchedule'])->name('loans.schedule.print');
        Route::post('/loans/{loan}/submit', [LoanController::class, 'submit'])->middleware('permission:loans.create')->name('loans.submit');
        Route::post('/loans/{loan}/approve', [LoanController::class, 'approve'])->middleware('permission:loans.approve')->name('loans.approve');
        Route::post('/loans/{loan}/cancel', [LoanController::class, 'cancel'])->middleware('permission:loans.approve')->name('loans.cancel');
        Route::get('/loans/{loan}/disburse', [LoanController::class, 'disburseForm'])->middleware('permission:loans.disburse')->name('loans.disburse');
        Route::post('/loans/{loan}/disburse', [LoanController::class, 'disburse'])->middleware('permission:loans.disburse')->name('loans.disburse.store');
        Route::post('/loans/{loan}/assign', [LoanController::class, 'assign'])->middleware('permission:loans.approve')->name('loans.assign');
        Route::get('/loans/{loan}/restructure', [LoanController::class, 'restructureForm'])->middleware('permission:loans.restructure')->name('loans.restructure');
        Route::post('/loans/{loan}/restructure', [LoanController::class, 'restructure'])->middleware(['permission:loans.restructure', 'password.confirm'])->name('loans.restructure.store');
        Route::post('/loans/{loan}/write-off', [LoanController::class, 'writeOff'])->middleware(['permission:loans.write_off', 'password.confirm'])->name('loans.write-off');
        Route::post('/loans/{loan}/waive', [LoanController::class, 'waive'])->middleware('permission:loans.waive')->name('loans.waive');
        Route::post('/loans/{loan}/settle', [LoanController::class, 'settle'])->middleware(['permission:loans.waive', 'permission:repayments.create'])->name('loans.settle');
        Route::post('/loans/{loan}/followups', [CollectionController::class, 'storeFollowup'])->middleware('permission:followups.create')->name('loans.followups.store');
        Route::post('/loans/{loan}/notes', [LoanController::class, 'addNote'])->name('loans.notes.store');
        Route::post('/loans/{loan}/agreement', [AgreementController::class, 'generate'])->middleware('permission:agreements.manage')->name('loans.agreement.generate');
    });

    // ---- Repayments / receipts
    Route::get('/payments/receive', [RepaymentController::class, 'receive'])->middleware('permission:repayments.create')->name('payments.receive');
    Route::middleware('permission:repayments.view')->group(function () {
        Route::get('/repayments', [RepaymentController::class, 'index'])->name('repayments.index');
        Route::get('/repayments/{repayment}/receipt', [RepaymentController::class, 'receipt'])->name('repayments.receipt');
        Route::get('/repayments/{repayment}/receipt.pdf', [RepaymentController::class, 'receiptPdf'])->name('repayments.receipt.pdf');
        Route::get('/repayments/{repayment}/proof', [RepaymentController::class, 'proof'])->name('repayments.proof');
    });

    // ---- Collections & overdue
    Route::middleware('permission:collections.view')->group(function () {
        Route::get('/collections', [CollectionController::class, 'calendar'])->name('collections.calendar');
        Route::get('/collections/sheet', [CollectionController::class, 'sheet'])->name('collections.sheet');
        Route::get('/overdue', [OverdueController::class, 'index'])->name('overdue.index');
    });

    // ---- Capital & partners
    Route::get('/capital', [CapitalController::class, 'index'])->middleware('permission:capital.view')->name('capital.index');
    Route::middleware('permission:capital.manage')->group(function () {
        Route::post('/capital/contributions', [CapitalController::class, 'contribute'])->name('capital.contribute');
        Route::post('/capital/withdrawals', [CapitalController::class, 'withdraw'])->name('capital.withdraw');
        Route::post('/capital/reinvest', [CapitalController::class, 'reinvest'])->name('capital.reinvest');
        Route::post('/capital/distribute', [CapitalController::class, 'distribute'])->name('capital.distribute');
    });
    Route::middleware('permission:partners.view')->group(function () {
        Route::get('/partners', [PartnerController::class, 'index'])->name('partners.index');
        Route::get('/partners/create', [PartnerController::class, 'create'])->middleware('permission:partners.manage')->name('partners.create');
        Route::post('/partners', [PartnerController::class, 'store'])->middleware('permission:partners.manage')->name('partners.store');
        Route::put('/partners/shares', [PartnerController::class, 'updateShares'])->middleware('permission:partners.manage')->name('partners.shares');
        Route::get('/partners/{partner}', [PartnerController::class, 'show'])->name('partners.show');
        Route::put('/partners/{partner}', [PartnerController::class, 'update'])->middleware('permission:partners.manage')->name('partners.update');
    });

    // ---- Cash accounts
    Route::middleware('permission:cash.view')->group(function () {
        Route::get('/cash', [CashAccountController::class, 'index'])->name('cash.index');
        Route::get('/cash/daily', [CashAccountController::class, 'daily'])->name('cash.daily');
        Route::get('/cash/transfer', [CashAccountController::class, 'transferForm'])->middleware('permission:cash.manage')->name('cash.transfer');
        Route::post('/cash/transfer', [CashAccountController::class, 'transfer'])->middleware('permission:cash.manage')->name('cash.transfer.store');
        Route::post('/cash', [CashAccountController::class, 'store'])->middleware('permission:cash.manage')->name('cash.store');
        Route::get('/cash/reconcile', [CashAccountController::class, 'reconcileForm'])->middleware('permission:cash.reconcile')->name('cash.reconcile');
        Route::post('/cash/reconcile', [CashAccountController::class, 'reconcile'])->middleware('permission:cash.reconcile')->name('cash.reconcile.store');
        Route::get('/cash/{cashAccount}', [CashAccountController::class, 'show'])->name('cash.show');
    });

    // ---- Expenses
    Route::middleware('permission:expenses.view')->group(function () {
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('/expenses/create', [ExpenseController::class, 'create'])->middleware('permission:expenses.create')->name('expenses.create');
        Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('permission:expenses.create')->name('expenses.store');
        Route::post('/expenses/{expense}/approve', [ExpenseController::class, 'approve'])->middleware('permission:expenses.approve')->name('expenses.approve');
        Route::post('/expenses/{expense}/reject', [ExpenseController::class, 'reject'])->middleware('permission:expenses.approve')->name('expenses.reject');
        Route::get('/expenses/{expense}/bill', [ExpenseController::class, 'bill'])->name('expenses.bill');
        Route::post('/expense-categories', [ExpenseController::class, 'storeCategory'])->middleware('permission:settings.manage')->name('expense-categories.store');
    });

    // ---- Agreements
    Route::middleware('permission:agreements.view')->group(function () {
        Route::get('/agreements', [AgreementController::class, 'index'])->name('agreements.index');
        Route::get('/agreements/{agreement}', [AgreementController::class, 'show'])->name('agreements.show');
        Route::get('/agreement-versions/{version}/pdf', [AgreementController::class, 'pdf'])->name('agreements.pdf');
        Route::get('/agreement-versions/{version}/sign', [AgreementController::class, 'signForm'])->middleware('permission:agreements.manage')->name('agreements.sign');
        Route::post('/agreement-versions/{version}/sign', [AgreementController::class, 'sign'])->middleware('permission:agreements.manage')->name('agreements.sign.store');
    });

    // ---- Transactions / ledger
    Route::middleware('permission:transactions.view')->group(function () {
        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/integrity', [TransactionController::class, 'integrity'])->name('transactions.integrity');
        Route::get('/transactions/{entry}', [TransactionController::class, 'show'])->name('transactions.show');
        Route::post('/transactions/{entry}/reverse', [TransactionController::class, 'reverse'])->middleware(['permission:transactions.reverse', 'password.confirm'])->name('transactions.reverse');
        Route::post('/adjustments/{adjustment}/reverse', [TransactionController::class, 'reverseAdjustment'])->middleware(['permission:transactions.reverse', 'password.confirm'])->name('adjustments.reverse');
    });

    // ---- Reports
    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/{report}/export/{format}', [ReportController::class, 'export'])->middleware('permission:reports.export')->name('reports.export');
    });

    // ---- Staff, logs, backups, settings
    Route::middleware(['permission:staff.manage'])->group(function () {
        Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
        Route::get('/staff/create', [StaffController::class, 'create'])->name('staff.create');
        Route::post('/staff', [StaffController::class, 'store'])->middleware('password.confirm')->name('staff.store');
        Route::get('/staff/{user}/edit', [StaffController::class, 'edit'])->name('staff.edit');
        Route::put('/staff/{user}', [StaffController::class, 'update'])->middleware('password.confirm')->name('staff.update');
        Route::post('/staff/{user}/password', [StaffController::class, 'resetPassword'])->middleware('password.confirm')->name('staff.password');
        Route::post('/staff/{user}/sessions', [StaffController::class, 'logoutSessions'])->name('staff.sessions');
    });
    Route::get('/activity', [ActivityLogController::class, 'index'])->middleware('permission:audit.view')->name('activity.index');
    Route::middleware(['permission:backups.manage'])->group(function () {
        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->middleware('password.confirm')->name('backups.store');
        Route::get('/backups/{backup}/download', [BackupController::class, 'download'])->middleware('password.confirm')->name('backups.download');
    });
    Route::middleware(['permission:settings.manage'])->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SettingsController::class, 'update'])->middleware('password.confirm')->name('settings.update');
        Route::post('/settings/periods', [SettingsController::class, 'storePeriod'])->middleware('permission:periods.lock')->name('settings.periods.store');
        Route::post('/settings/periods/{period}/toggle', [SettingsController::class, 'togglePeriod'])->middleware(['permission:periods.lock', 'password.confirm'])->name('settings.periods.toggle');
    });

    // ---- Own profile / security / sessions
    Route::get('/profile/security', [ProfileController::class, 'security'])->name('profile.security');
    Route::delete('/profile/sessions/{id}', [ProfileController::class, 'destroySession'])->name('profile.sessions.destroy');
    Route::post('/profile/sessions/others', [ProfileController::class, 'logoutOthers'])->name('profile.sessions.others');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');
});
