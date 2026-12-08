<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S15.5 Leads put in their own money and declare conflicts; investors follow leads. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('syndicates', function (Blueprint $table) {
            $table->unsignedBigInteger('lead_amount')->nullable();
            $table->text('conflicts')->nullable();
        });
        Schema::create('lead_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'lead_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_follows');
        Schema::table('syndicates', function (Blueprint $table) {
            $table->dropColumn(['lead_amount', 'conflicts']);
        });
    }
};
