<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreements', function (Blueprint $table) {
            $table->id();
            $table->string('agreement_number', 30)->unique();
            $table->foreignId('loan_id')->constrained('loans')->restrictOnDelete();
            $table->foreignId('borrower_id')->constrained('borrowers')->restrictOnDelete();
            $table->string('status', 20)->default('draft'); // draft | signed | superseded | void
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('agreement_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('language', 5)->default('hi');
            $table->json('terms_snapshot');
            $table->string('terms_hash', 64);
            $table->text('consent_text');
            $table->longText('rendered_html')->nullable();
            $table->string('pdf_path')->nullable();
            $table->string('pdf_sha256', 64)->nullable();
            $table->string('status', 20)->default('draft'); // draft | signed | superseded
            $table->string('witness_name', 150)->nullable();
            $table->string('witness_address', 255)->nullable();
            $table->string('place', 100)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agreement_id', 'version_no']);
        });

        Schema::table('agreements', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('agreement_versions')->nullOnDelete();
        });

        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_version_id')->constrained('agreement_versions')->restrictOnDelete();
            $table->string('signer_type', 15); // borrower | lender | witness | guarantor
            $table->string('signer_name', 150);
            $table->string('image_path');
            $table->string('image_sha256', 64);
            $table->text('acknowledgement_text');
            $table->timestamp('signed_at');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->foreignId('captured_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agreement_version_id', 'signer_type']);
        });

        // Database-level immutability for the ledger (MySQL/MariaDB). Application-level guards
        // also exist in the models; triggers are a second line of defence. Hosts that refuse
        // TRIGGER privilege still work (the application guard remains active).
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            try {
                DB::unprepared('DROP TRIGGER IF EXISTS trg_journal_lines_no_update');
                DB::unprepared('DROP TRIGGER IF EXISTS trg_journal_lines_no_delete');
                DB::unprepared('DROP TRIGGER IF EXISTS trg_journal_entries_no_delete');
                DB::unprepared("CREATE TRIGGER trg_journal_lines_no_update BEFORE UPDATE ON journal_lines FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'journal_lines are immutable; post a reversal instead'");
                DB::unprepared("CREATE TRIGGER trg_journal_lines_no_delete BEFORE DELETE ON journal_lines FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'journal_lines cannot be deleted; post a reversal instead'");
                DB::unprepared("CREATE TRIGGER trg_journal_entries_no_delete BEFORE DELETE ON journal_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'journal_entries cannot be deleted; post a reversal instead'");
            } catch (Throwable $e) {
                logger()->warning('Ledger triggers not created (insufficient privilege?): '.$e->getMessage());
            }
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_journal_lines_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_journal_lines_no_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_journal_entries_no_delete');
        }
        Schema::dropIfExists('signatures');
        Schema::table('agreements', fn (Blueprint $t) => $t->dropForeign(['current_version_id']));
        Schema::dropIfExists('agreement_versions');
        Schema::dropIfExists('agreements');
    }
};
