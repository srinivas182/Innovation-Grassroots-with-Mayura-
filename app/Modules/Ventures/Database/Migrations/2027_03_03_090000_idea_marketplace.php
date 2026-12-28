<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S55 Idea marketplace (client brief 28 Dec 2026): pure ideas and prototypes for sale, an ownership declaration,
 * proof for prototypes, listing / unlock / featured fees that HQ can subsidise, and buyer preferences for matching.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ideas', function (Blueprint $table) {
            $table->text('problem')->nullable()->after('teaser');
            $table->string('ownership', 20)->nullable()->after('status');
            $table->json('declaration')->nullable()->after('ownership');
            $table->foreignId('proof_document_id')->nullable()->after('declaration')->constrained('documents')->nullOnDelete();
            $table->timestamp('proof_verified_at')->nullable()->after('proof_document_id');
            $table->foreignId('proof_verified_by')->nullable()->after('proof_verified_at')->constrained('users')->nullOnDelete();
            $table->string('listing_fee', 20)->nullable()->after('proof_verified_by');
            $table->string('fee_note', 200)->nullable()->after('listing_fee');
            $table->timestamp('featured_until')->nullable()->after('fee_note');
            $table->unsignedInteger('views')->default(0)->after('featured_until');
            $table->index(['status', 'sector', 'featured_until']);
        });
        Schema::table('idea_buyer_profiles', function (Blueprint $table) {
            $table->json('kinds')->nullable()->after('interests');
            $table->json('deals')->nullable()->after('kinds');
            $table->unsignedInteger('budget_max')->nullable()->after('deals');
            $table->unsignedInteger('extra_unlocks')->default(0)->after('budget_max');
        });
        Schema::table('idea_unlocks', function (Blueprint $table) {
            $table->boolean('used_credit')->default(false)->after('buyer_id');
        });
        // Which fee an invoice pays for, so the right thing happens once it is paid.
        Schema::create('idea_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('idea_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('fee', 20);
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('amount_cents');
            $table->string('status', 20)->default('due');
            $table->string('covered_reason', 200)->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idea_fees');
        Schema::table('idea_unlocks', fn (Blueprint $table) => $table->dropColumn('used_credit'));
        Schema::table('idea_buyer_profiles', fn (Blueprint $table) => $table->dropColumn(['kinds', 'deals', 'budget_max', 'extra_unlocks']));
        Schema::table('ideas', function (Blueprint $table) {
            $table->dropIndex(['status', 'sector', 'featured_until']);
            $table->dropConstrainedForeignId('proof_document_id');
            $table->dropConstrainedForeignId('proof_verified_by');
            $table->dropColumn(['problem', 'ownership', 'declaration', 'proof_verified_at', 'listing_fee', 'fee_note', 'featured_until', 'views']);
        });
    }
};
