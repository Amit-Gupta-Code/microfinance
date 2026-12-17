<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Borrower KYC. Full Aadhaar numbers and biometrics are NEVER stored.
 * Identity numbers are encrypted at rest; files live on the private disk, encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('borrowers', function (Blueprint $table) {
            $table->id();
            $table->string('borrower_code', 20)->unique();
            $table->string('full_name', 150)->index();
            $table->string('relation_type', 10)->default('father'); // father | husband | wife | mother | other
            $table->string('relation_name', 150)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('mobile', 15)->index();
            $table->string('alt_mobile', 15)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('occupation', 120)->nullable();
            $table->unsignedBigInteger('monthly_income')->nullable();
            $table->unsignedBigInteger('monthly_expenses')->nullable();
            $table->unsignedBigInteger('existing_obligations')->nullable();
            $table->text('existing_obligations_notes')->nullable();
            $table->foreignId('assigned_staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 15)->default('active');
            $table->string('kyc_status', 15)->default('pending'); // pending | verified | incomplete
            $table->text('notes')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('borrower_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained('borrowers')->cascadeOnDelete();
            $table->string('type', 10)->default('current');
            $table->string('village', 100)->nullable()->index();
            $table->string('panchayat', 100)->nullable();
            $table->string('post_office', 100)->nullable();
            $table->string('police_station', 100)->nullable();
            $table->string('block', 100)->nullable();
            $table->string('district', 100)->nullable()->index();
            $table->string('state', 60)->default('Bihar');
            $table->string('pincode', 6)->nullable();
            $table->text('full_address')->nullable();
            $table->string('landmark', 150)->nullable();
            $table->timestamps();
            $table->unique(['borrower_id', 'type']);
        });

        Schema::create('guarantors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained('borrowers')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('relationship', 60)->nullable();
            $table->string('mobile', 15)->nullable();
            $table->text('address')->nullable();
            $table->boolean('consent_given')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->boolean('signature_acknowledged')->default(false);
            $table->string('signature_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('borrower_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained('borrowers')->restrictOnDelete();
            $table->foreignId('guarantor_id')->nullable()->constrained('guarantors')->nullOnDelete();
            $table->string('document_type', 40); // aadhaar_masked | pan | voter_id | address_proof | other ...
            $table->text('id_number_encrypted')->nullable();
            $table->string('id_number_masked', 30)->nullable();
            $table->string('file_path')->nullable();
            $table->text('original_name')->nullable(); // encrypted cast
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->string('verification_status', 15)->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_notes', 255)->nullable();
            $table->date('retention_until')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('borrower_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained('borrowers')->cascadeOnDelete();
            $table->string('consent_type', 40);
            $table->text('consent_text');
            $table->text('purpose');
            $table->string('retention_period', 120);
            $table->string('consent_version', 20)->default('1.0');
            $table->timestamp('given_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['borrower_consents', 'borrower_documents', 'guarantors', 'borrower_addresses', 'borrowers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
