<?php

use App\Modules\Platform\Legal\LegalDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** S6-C: investor workspace, commitments, legal templates and signed documents, round close, listing fee. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('shared')->default(false);
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('investor_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('agenda', 500);
            $table->json('proposed_times');
            $table->timestamp('scheduled_at')->nullable();
            $table->string('join_url', 255)->nullable();
            $table->string('status', 12)->default('requested');
            $table->timestamps();
        });

        Schema::create('investor_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('investor_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('decision', 12);
            $table->string('reason', 30)->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('created_at');
            $table->index(['venture_id', 'user_id']);
        });

        Schema::create('legal_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('title', 120);
            $table->string('description', 255);
            $table->timestamps();
        });

        Schema::create('legal_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->timestamp('created_at');
            $table->unique(['legal_template_id', 'version']);
        });

        Schema::create('legal_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_template_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('venture_id')->nullable()->constrained()->nullOnDelete();
            $table->nullableMorphs('subject');
            $table->string('title', 160);
            $table->longText('body');
            $table->string('body_hash', 64);
            $table->json('parties');
            $table->string('status', 20)->default('awaiting_signatures');
            $table->foreignId('signed_pdf_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('legal_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->string('name', 160);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('code_channel', 10)->nullable();
            $table->timestamp('signed_at');
            $table->unique(['legal_document_id', 'user_id']);
        });

        Schema::create('commitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('status', 20)->default('awaiting_signature');
            $table->foreignId('legal_document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('round_id')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
        });

        Schema::create('funding_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12);
            $table->decimal('price_per_share', 14, 4);
            $table->json('holders_before');
            $table->json('other_investors')->nullable();
            $table->json('cap_table');
            $table->unsignedBigInteger('total_raised');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('ventures', function (Blueprint $table) {
            $table->timestamp('listing_fee_paid_at')->nullable();
            $table->timestamp('listing_fee_waived_at')->nullable();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('venture_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('investor_profiles', function (Blueprint $table) {
            $table->boolean('portfolio_public')->default(false);
            $table->boolean('portfolio_amounts')->default(false);
        });

        // Starting versions of the legal templates (decision 2), each waiting for a lawyer's review.
        foreach (LegalDefaults::TEMPLATES as $key => [$title, $description]) {
            $id = DB::table('legal_templates')->insertGetId(['key' => $key, 'title' => $title, 'description' => $description, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('legal_template_versions')->insert(['legal_template_id' => $id, 'version' => 1, 'body' => LegalDefaults::body($key), 'created_at' => now()]);
        }

        DB::table('plans')->insert([
            'key' => 'listing_package', 'name' => 'Listing package', 'audience' => 'venture_listing', 'interval' => 'once', 'price_cents' => 100000,
            'features' => json_encode(['Listed for investors after due diligence', 'Investor workspace, Q&A and meetings', 'Deal documents and round close']),
            'active' => true, 'sort' => 9, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('plans')->where('key', 'listing_package')->delete();
        Schema::table('investor_profiles', fn (Blueprint $table) => $table->dropColumn(['portfolio_public', 'portfolio_amounts']));
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropConstrainedForeignId('venture_id'));
        Schema::table('ventures', fn (Blueprint $table) => $table->dropColumn(['listing_fee_paid_at', 'listing_fee_waived_at']));
        Schema::dropIfExists('funding_rounds');
        Schema::dropIfExists('commitments');
        Schema::dropIfExists('legal_signatures');
        Schema::dropIfExists('legal_documents');
        Schema::dropIfExists('legal_template_versions');
        Schema::dropIfExists('legal_templates');
        Schema::dropIfExists('investor_decisions');
        Schema::dropIfExists('investor_notes');
        Schema::dropIfExists('investor_meetings');
        Schema::dropIfExists('investor_questions');
    }
};
