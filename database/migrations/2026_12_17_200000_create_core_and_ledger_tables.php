<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Core configuration + immutable double-entry ledger.
 * All money columns are integer PAISE (1 rupee = 100 paise). Never floats.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique(); // e.g. RCT-2026
            $table->unsignedInteger('last_value')->default(0);
            $table->timestamps();
        });

        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('name_hi', 150)->nullable();
            $table->string('type', 20); // asset, liability, equity, income, expense
            $table->string('subtype', 40)->nullable()->index(); // cash, loan_receivable, partner_capital ...
            $table->string('normal_balance', 6); // debit | credit
            $table->foreignId('parent_id')->nullable()->constrained('chart_of_accounts')->restrictOnDelete();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('accounting_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 10)->default('open'); // open | locked
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['start_date', 'end_date']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('entry_number', 30)->unique();
            $table->date('entry_date')->index();
            $table->string('type', 40)->index();
            $table->string('description', 500);
            $table->string('source_type', 120)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('borrower_id')->nullable()->index();
            $table->unsignedBigInteger('loan_id')->nullable()->index();
            $table->unsignedBigInteger('partner_id')->nullable()->index();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->unsignedBigInteger('total_amount');
            $table->string('status', 20)->default('posted');
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->string('memo', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['account_id', 'journal_entry_id']);
        });

        // A line is either a debit or a credit, never both, never zero.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'])) {
            DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT chk_jl_one_side CHECK ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0))');
            DB::statement('ALTER TABLE journal_entries ADD CONSTRAINT chk_je_amount CHECK (total_amount > 0)');
        }

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 20)->default('activity')->index(); // activity | financial | security
            $table->string('action', 80)->index();
            $table->string('auditable_type', 120)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->unsignedBigInteger('borrower_id')->nullable()->index();
            $table->unsignedBigInteger('loan_id')->nullable()->index();
            $table->string('reference', 60)->nullable()->index();
            $table->date('effective_date')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['auditable_type', 'auditable_id']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->string('type', 20)->default('manual'); // manual | scheduled
            $table->string('status', 20)->default('completed');
            $table->boolean('includes_files')->default(true);
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->morphs('notable');
            $table->text('body');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notes', 'backups', 'notifications', 'audit_logs', 'journal_lines', 'journal_entries',
            'accounting_periods', 'chart_of_accounts', 'number_sequences', 'business_settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
