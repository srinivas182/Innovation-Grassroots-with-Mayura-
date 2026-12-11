<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S19.1 Prototype evidence for the venture passport: a readiness level, who tested it, and staff verification. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prototype_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->unsignedInteger('users_tested')->default(0);
            $table->string('summary', 1000);
            $table->string('media_url', 500)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('verification_note', 500)->nullable();
            $table->timestamps();
            $table->index(['venture_id', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prototype_evidence');
    }
};
