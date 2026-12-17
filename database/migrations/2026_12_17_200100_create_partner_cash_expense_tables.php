<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('partner_code', 20)->unique();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->string('mobile', 15)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('type', 10)->default('partner'); // owner | partner
            $table->decimal('profit_share_percent', 7, 4)->default(0);
            $table->date('joined_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('capital_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('profit_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('cash_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('name_hi', 120)->nullable();
            $table->string('type', 10); // office | owner | partner | staff | bank
            $table->foreignId('account_id')->unique()->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('bank_details', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('cash_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_number', 30)->unique();
            $table->date('transfer_date');
            $table->foreignId('from_cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->foreignId('to_cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->text('notes')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('status', 20)->default('posted');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('partner_contributions', function (Blueprint $table) {
            $table->id();
            $table->string('contribution_number', 30)->unique();
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->string('type', 20); // opening | additional | reinvestment
            $table->unsignedBigInteger('amount');
            $table->date('contribution_date');
            $table->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('document_path')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('posted');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('partner_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->string('withdrawal_number', 30)->unique();
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->string('type', 20); // capital | profit
            $table->unsignedBigInteger('amount');
            $table->date('withdrawal_date');
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('document_path')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('posted');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('profit_distributions', function (Blueprint $table) {
            $table->id();
            $table->string('distribution_number', 30)->unique();
            $table->date('distribution_date');
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedBigInteger('total_amount');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('posted');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('profit_distribution_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profit_distribution_id')->constrained('profit_distributions')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->decimal('share_percent', 7, 4);
            $table->unsignedBigInteger('amount');
            $table->timestamps();
        });

        Schema::create('cash_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->date('reconciliation_date');
            $table->bigInteger('recorded_balance');
            $table->bigInteger('physical_balance');
            $table->bigInteger('difference');
            $table->json('denominations')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('adjustment_journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('status', 20); // matched | difference_noted | adjusted
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('name_hi', 100)->nullable();
            $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_number', 30)->unique();
            $table->date('expense_date')->index();
            $table->unsignedBigInteger('amount');
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->foreignId('paid_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('paid_by_name', 120)->nullable();
            $table->string('description', 500);
            $table->string('bill_path')->nullable();
            $table->string('approval_status', 20)->default('pending'); // pending | approved | rejected
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('status', 20)->default('pending'); // pending | posted | rejected | reversed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'])) {
            DB::statement('ALTER TABLE cash_transfers ADD CONSTRAINT chk_ct CHECK (amount > 0 AND from_cash_account_id <> to_cash_account_id)');
            DB::statement('ALTER TABLE partner_contributions ADD CONSTRAINT chk_pc_amt CHECK (amount > 0)');
            DB::statement('ALTER TABLE partner_withdrawals ADD CONSTRAINT chk_pw_amt CHECK (amount > 0)');
            DB::statement('ALTER TABLE expenses ADD CONSTRAINT chk_exp_amt CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        foreach (['expenses', 'expense_categories', 'cash_reconciliations', 'profit_distribution_shares',
            'profit_distributions', 'partner_withdrawals', 'partner_contributions', 'cash_transfers',
            'cash_accounts', 'partners'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
