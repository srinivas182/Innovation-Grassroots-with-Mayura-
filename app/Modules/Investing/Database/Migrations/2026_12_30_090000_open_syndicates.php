<?php

use App\Modules\Platform\Legal\LegalDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S14 Syndicates go live: a lead raises from backers for one deal; backers pay into escrow and the
 * nominee partner holds the shares in one account per syndicate. Backings are commitments with a
 * syndicate, so escrow, FICA and success fees work exactly as for direct commitments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('syndicates', function (Blueprint $table) {
            $table->string('name', 120)->default('');
            $table->string('slug', 140)->nullable()->unique();
            $table->timestamp('closes_at')->nullable();
            $table->foreignId('club_proposal_id')->nullable()->constrained('investment_club_proposals')->nullOnDelete();
            $table->foreignId('nominee_partner_id')->nullable()->constrained('investment_partners')->nullOnDelete();
            $table->string('nominee_reference', 120)->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
        });

        Schema::table('commitments', function (Blueprint $table) {
            $table->foreignId('syndicate_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('syndicate_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('syndicate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->text('body');
            $table->timestamps();
        });

        if (! DB::table('legal_templates')->where('key', 'syndicate_agreement')->exists()) {
            [$title, $description] = LegalDefaults::TEMPLATES['syndicate_agreement'];
            $id = DB::table('legal_templates')->insertGetId(['key' => 'syndicate_agreement', 'title' => $title, 'description' => $description, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('legal_template_versions')->insert(['legal_template_id' => $id, 'version' => 1, 'body' => LegalDefaults::body('syndicate_agreement'), 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('syndicate_updates');
        Schema::table('commitments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('syndicate_id');
        });
        Schema::table('syndicates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('club_proposal_id');
            $table->dropConstrainedForeignId('nominee_partner_id');
            $table->dropUnique(['slug']);
            $table->dropColumn(['name', 'slug', 'closes_at', 'nominee_reference', 'opened_at', 'closed_at', 'cancel_reason']);
        });
    }
};
