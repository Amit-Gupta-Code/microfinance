<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('name_hi', 120)->nullable();
            $table->string('interest_method', 20);
            $table->decimal('interest_rate', 12, 6)->nullable();
            $table->string('rate_period', 10)->nullable();
            $table->string('default_frequency', 15)->default('monthly');
            $table->unsignedInteger('default_duration_value')->default(12);
            $table->string('default_duration_unit', 10)->default('months');
            $table->unsignedBigInteger('max_principal')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->string('loan_number', 20)->unique();
            $table->foreignId('borrower_id')->constrained('borrowers')->restrictOnDelete();
            $table->foreignId('loan_product_id')->nullable()->constrained('loan_products')->nullOnDelete();
            $table->foreignId('guarantor_id')->nullable()->constrained('guarantors')->nullOnDelete();
            $table->unsignedBigInteger('principal');
            $table->string('interest_method', 20); // fixed_amount | flat_rate | simple_annual | reducing_emi
            $table->decimal('interest_rate', 12, 6)->nullable(); // percent
            $table->string('rate_period', 10)->nullable(); // term | monthly | annual
            $table->unsignedBigInteger('fixed_interest_amount')->nullable();
            $table->unsignedInteger('duration_value');
            $table->string('duration_unit', 10); // days | weeks | months
            $table->unsignedInteger('term_days');
            $table->string('frequency', 15); // daily | weekly | fortnightly | monthly | single | custom
            $table->unsignedInteger('installments_count');
            $table->date('start_date');
            $table->date('first_due_date');
            $table->date('maturity_date');
            $table->unsignedBigInteger('total_interest');
            $table->unsignedBigInteger('total_payable');
            $table->unsignedBigInteger('installment_amount');
            $table->decimal('annualized_rate', 12, 4)->default(0);
            $table->unsignedBigInteger('processing_fee')->default(0);
            $table->string('purpose', 255)->nullable();
            $table->foreignId('funding_cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->foreignId('responsible_partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->foreignId('assigned_staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('draft')->index();
            $table->boolean('is_restructured')->default(false);
            $table->unsignedInteger('schedule_version')->default(1);
            $table->string('allocation_policy', 20)->default('interest_first');
            $table->json('terms_snapshot')->nullable();
            $table->json('calculation_notes')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->date('disbursed_on')->nullable();
            $table->date('closed_on')->nullable();
            $table->text('cancelled_reason')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('loan_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->restrictOnDelete();
            $table->unsignedInteger('schedule_version')->default(1);
            $table->unsignedInteger('installment_no');
            $table->date('due_date')->index();
            $table->unsignedBigInteger('principal_due');
            $table->unsignedBigInteger('interest_due');
            $table->unsignedBigInteger('total_due');
            $table->unsignedBigInteger('principal_paid')->default(0);
            $table->unsignedBigInteger('interest_paid')->default(0);
            $table->unsignedBigInteger('principal_waived')->default(0);
            $table->unsignedBigInteger('interest_waived')->default(0);
            $table->string('status', 15)->default('pending'); // pending | partial | paid | waived | written_off | superseded
            $table->boolean('is_current')->default(true);
            $table->date('paid_on')->nullable();
            $table->timestamps();
            $table->unique(['loan_id', 'schedule_version', 'installment_no']);
            $table->index(['is_current', 'due_date', 'status']);
        });

        Schema::create('loan_disbursements', function (Blueprint $table) {
            $table->id();
            $table->string('disbursement_number', 30)->unique();
            $table->foreignId('loan_id')->constrained('loans')->restrictOnDelete();
            $table->date('disbursed_on');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('processing_fee_collected')->default(0);
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->string('payment_method', 30)->default('cash');
            $table->string('external_reference', 100)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('status', 20)->default('posted');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('repayments', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 30)->unique();
            $table->foreignId('loan_id')->constrained('loans')->restrictOnDelete();
            $table->foreignId('borrower_id')->constrained('borrowers')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('principal_amount');
            $table->unsignedBigInteger('interest_amount');
            $table->date('received_on')->index();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->string('payment_method', 30)->default('cash');
            $table->string('external_reference', 100)->nullable();
            $table->string('payment_type', 20)->default('installment');
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->string('proof_path')->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('status', 20)->default('posted');
            $table->text('reversal_reason')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('repayment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repayment_id')->constrained('repayments')->restrictOnDelete();
            $table->foreignId('loan_installment_id')->constrained('loan_installments')->restrictOnDelete();
            $table->unsignedBigInteger('principal_amount')->default(0);
            $table->unsignedBigInteger('interest_amount')->default(0);
            $table->timestamps();
        });

        Schema::create('loan_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('adjustment_number', 30)->unique();
            $table->foreignId('loan_id')->constrained('loans')->restrictOnDelete();
            $table->string('type', 30); // interest_waiver | principal_waiver
            $table->unsignedBigInteger('amount');
            $table->date('adjustment_date');
            $table->text('reason');
            $table->json('details')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('status', 20)->default('posted');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('loan_restructures', function (Blueprint $table) {
            $table->id();
            $table->string('restructure_number', 30)->unique();
            $table->foreignId('loan_id')->constrained('loans')->restrictOnDelete();
            $table->date('restructure_date');
            $table->unsignedInteger('old_schedule_version');
            $table->unsignedInteger('new_schedule_version');
            $table->unsignedBigInteger('outstanding_principal');
            $table->unsignedBigInteger('old_remaining_interest');
            $table->unsignedBigInteger('new_interest');
            $table->unsignedInteger('new_installments_count');
            $table->string('new_frequency', 15);
            $table->date('new_first_due_date');
            $table->text('reason');
            $table->json('old_terms')->nullable();
            $table->json('new_terms')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('loan_write_offs', function (Blueprint $table) {
            $table->id();
            $table->string('write_off_number', 30)->unique();
            $table->foreignId('loan_id')->constrained('loans')->restrictOnDelete();
            $table->date('write_off_date');
            $table->unsignedBigInteger('principal_amount');
            $table->unsignedBigInteger('interest_amount');
            $table->text('reason');
            $table->json('details')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('status', 20)->default('posted');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('collection_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->foreignId('borrower_id')->constrained('borrowers')->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('users')->restrictOnDelete();
            $table->date('assigned_from');
            $table->date('assigned_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['staff_id', 'is_active']);
        });

        Schema::create('collection_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->foreignId('borrower_id')->constrained('borrowers')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('followup_date');
            $table->string('contact_type', 15); // call | visit | note
            $table->string('outcome', 20); // contacted | not_reachable | promised | paid | refused | other
            $table->text('notes')->nullable();
            $table->date('promise_to_pay_date')->nullable();
            $table->unsignedBigInteger('promise_amount')->nullable();
            $table->date('next_followup_date')->nullable()->index();
            $table->timestamps();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'])) {
            DB::statement('ALTER TABLE loans ADD CONSTRAINT chk_loan_principal CHECK (principal > 0 AND total_payable = principal + total_interest)');
            DB::statement('ALTER TABLE loan_installments ADD CONSTRAINT chk_inst_totals CHECK (total_due = principal_due + interest_due AND principal_paid + principal_waived <= principal_due AND interest_paid + interest_waived <= interest_due)');
            DB::statement('ALTER TABLE repayments ADD CONSTRAINT chk_rep_split CHECK (amount > 0 AND amount = principal_amount + interest_amount)');
        }
    }

    public function down(): void
    {
        foreach (['collection_followups', 'collection_assignments', 'loan_write_offs', 'loan_restructures',
            'loan_adjustments', 'repayment_allocations', 'repayments', 'loan_disbursements',
            'loan_installments', 'loans', 'loan_products'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
