<?php

namespace App\Providers;

use App\Models\Agreement;
use App\Models\Borrower;
use App\Models\BorrowerDocument;
use App\Models\Loan;
use App\Models\Repayment;
use App\Policies\AgreementPolicy;
use App\Policies\BorrowerPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\LoanPolicy;
use App\Policies\RepaymentPolicy;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Borrower::class, BorrowerPolicy::class);
        Gate::policy(Loan::class, LoanPolicy::class);
        Gate::policy(BorrowerDocument::class, DocumentPolicy::class);
        Gate::policy(Repayment::class, RepaymentPolicy::class);
        Gate::policy(Agreement::class, AgreementPolicy::class);

        Paginator::defaultView('components.pagination');

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // ---- security event log
        Event::listen(Login::class, function (Login $e) {
            $e->user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->saveQuietly();
            app(AuditLogger::class)->security('login.success', [], $e->user->id);
        });
        Event::listen(Logout::class, fn (Logout $e) => $e->user && app(AuditLogger::class)->security('logout', [], $e->user->id));
        Event::listen(Lockout::class, fn (Lockout $e) => app(AuditLogger::class)->security('login.lockout', ['email' => mb_substr((string) $e->request->email, 0, 120)]));
        Event::listen(Failed::class, fn (Failed $e) => null); // already logged in authenticateUsing (avoids duplicates)
        Event::listen(PasswordReset::class, fn (PasswordReset $e) => app(AuditLogger::class)->security('password.reset', [], $e->user->id));
        Event::listen(TwoFactorAuthenticationConfirmed::class, fn ($e) => app(AuditLogger::class)->security('2fa.enabled', [], $e->user->id));
        Event::listen(TwoFactorAuthenticationDisabled::class, fn ($e) => app(AuditLogger::class)->security('2fa.disabled', [], $e->user->id));
    }
}
