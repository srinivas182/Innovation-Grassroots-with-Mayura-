<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S58 Issues 30 Dec: a mentored team records its prototype in the workspace, before it has registered a venture.
 * The prototype then belongs to the team; venture_id stays for prototypes recorded on a venture.
 * Also: an idea buyer can say they have paid into escrow, so HQ knows to check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prototype_evidence', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->after('venture_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('venture_id')->nullable()->change();
        });
        // The buyer says they have paid into escrow, so HQ knows to look for the money.
        Schema::table('idea_offers', function (Blueprint $table) {
            $table->timestamp('buyer_paid_at')->nullable()->after('funds_received_at');
            $table->string('buyer_paid_note', 200)->nullable()->after('buyer_paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('idea_offers', fn (Blueprint $table) => $table->dropColumn(['buyer_paid_at', 'buyer_paid_note']));
        Schema::table('prototype_evidence', function (Blueprint $table) {
            $table->dropConstrainedForeignId('team_id');
        });
    }
};
