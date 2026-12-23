<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S46 How long the mentor commits to support a team (minutes 23 Dec, point 4). Null means "until the team no longer needs it". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mentor_offers', fn (Blueprint $table) => $table->unsignedSmallInteger('support_months')->nullable());
    }

    public function down(): void
    {
        Schema::table('mentor_offers', fn (Blueprint $table) => $table->dropColumn('support_months'));
    }
};
