<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S59 Minutes of 30 Dec: the paperwork around an idea sale and HQ's document checks.
 * - seller_bank_accounts: where the seller is paid (encrypted), asked once and filled in next time.
 * - idea_offers: the buyer's proof of payment, HQ's receipt, HQ's payout slip, the invoice number and the certificate code.
 * - documents: HQ's check of each venture document (verified, or a new file needed with a note).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('bank');
            $table->timestamps();
        });
        Schema::table('idea_offers', function (Blueprint $table) {
            $table->foreignId('buyer_proof_document_id')->nullable()->after('buyer_paid_note')->constrained('documents')->nullOnDelete();
            $table->foreignId('hq_receipt_document_id')->nullable()->after('buyer_proof_document_id')->constrained('documents')->nullOnDelete();
            $table->foreignId('payout_proof_document_id')->nullable()->after('hq_receipt_document_id')->constrained('documents')->nullOnDelete();
            $table->text('seller_bank')->nullable()->after('payout_proof_document_id');
            $table->string('invoice_number', 30)->nullable()->unique()->after('seller_bank');
            $table->timestamp('invoice_issued_at')->nullable()->after('invoice_number');
            $table->string('certificate_code', 20)->nullable()->unique()->after('invoice_issued_at');
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->string('review_status', 20)->nullable()->after('checksum');
            $table->foreignId('reviewed_by')->nullable()->after('review_status')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->string('review_note', 300)->nullable()->after('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['review_status', 'reviewed_at', 'review_note']);
        });
        Schema::table('idea_offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('buyer_proof_document_id');
            $table->dropConstrainedForeignId('hq_receipt_document_id');
            $table->dropConstrainedForeignId('payout_proof_document_id');
            $table->dropUnique(['invoice_number']);
            $table->dropUnique(['certificate_code']);
            $table->dropColumn(['seller_bank', 'invoice_number', 'invoice_issued_at', 'certificate_code']);
        });
        Schema::dropIfExists('seller_bank_accounts');
    }
};
