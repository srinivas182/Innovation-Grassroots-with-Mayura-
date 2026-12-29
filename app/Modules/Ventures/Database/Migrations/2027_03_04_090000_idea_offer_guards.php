<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S56 An offer records the organisation the buyer acts for, and a mentor's declaration when they mentor the seller. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('idea_offers', function (Blueprint $table) {
            $table->string('organisation', 150)->nullable()->after('buyer_id');
            $table->timestamp('mentor_declared_at')->nullable()->after('organisation');
        });
    }

    public function down(): void
    {
        Schema::table('idea_offers', fn (Blueprint $table) => $table->dropColumn(['organisation', 'mentor_declared_at']));
    }
};
