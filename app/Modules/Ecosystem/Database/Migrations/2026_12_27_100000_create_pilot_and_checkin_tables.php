<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S11.2 The pilot cohort flag and the day-7 and day-30 check-in surveys. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cohorts', function (Blueprint $table) {
            $table->boolean('is_pilot')->default(false)->after('invite_code');
        });

        Schema::create('checkin_surveys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('day');
            $table->unsignedTinyInteger('score')->nullable();
            $table->text('hard')->nullable();
            $table->text('wish')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkin_surveys');
        Schema::table('cohorts', function (Blueprint $table) {
            $table->dropColumn('is_pilot');
        });
    }
};
