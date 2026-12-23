<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S42 The signed evidence of a mentorship: click-to-sign statements (the agreement, monthly hours) and the issued
 * Mentorship Record PDFs, each with a code anyone can check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('record_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentorship_id')->constrained()->cascadeOnDelete();
            $table->string('item', 40);
            $table->string('side', 10);
            $table->foreignId('user_id')->constrained();
            $table->text('statement');
            $table->string('statement_hash', 64);
            $table->timestamp('signed_at');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unique(['mentorship_id', 'item', 'side']);
        });
        Schema::create('mentorship_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentorship_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16)->unique();
            $table->string('content_hash', 64);
            $table->json('summary');
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('issued_by')->constrained('users');
            $table->timestamp('issued_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_records');
        Schema::dropIfExists('record_signatures');
    }
};
