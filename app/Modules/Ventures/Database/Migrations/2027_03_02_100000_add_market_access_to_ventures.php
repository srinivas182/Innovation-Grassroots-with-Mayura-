<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S54 An existing business that applies directly (not through a mentorship team) reaches investors once HQ approves
 * its due diligence. Teams of learners and innovators need the Venture Builder certificate instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventures', function (Blueprint $table) {
            $table->timestamp('market_access_at')->nullable()->after('listed_at');
            $table->string('market_access_note', 300)->nullable()->after('market_access_at');
        });
    }

    public function down(): void
    {
        Schema::table('ventures', function (Blueprint $table) {
            $table->dropColumn(['market_access_at', 'market_access_note']);
        });
    }
};
