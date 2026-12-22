<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S28 Staff remarks on each step of a Verified member check (the ID photo, the code of conduct, a reference...). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_check_remarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_check_id')->constrained()->cascadeOnDelete();
            $table->string('step', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['member_check_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_check_remarks');
    }
};
