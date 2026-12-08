<?php

use App\Modules\Platform\Legal\LegalDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** S8-C The Idea Bank: registered ideas, buyers, NDA unlocks, offers, negotiation and deals. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ideas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('title', 160);
            $table->string('teaser', 600);
            $table->longText('body');
            $table->string('sector', 40);
            $table->string('deal', 20);
            $table->unsignedBigInteger('asking_price')->nullable();
            $table->char('fingerprint', 64)->nullable()->index();
            $table->timestamp('registered_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();
        });

        Schema::create('idea_buyer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('organisation', 160)->nullable();
            $table->json('interests')->nullable();
            $table->text('about')->nullable();
            $table->timestamps();
        });

        Schema::create('idea_unlocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('idea_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('legal_document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
            $table->unique(['idea_id', 'buyer_id']);
        });

        Schema::create('idea_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('idea_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->string('deal', 20);
            $table->unsignedBigInteger('amount');
            $table->text('terms')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('waiting_on')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('legal_document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('concluded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('idea_offer_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('idea_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedBigInteger('amount')->nullable();
            $table->text('body')->nullable();
            $table->timestamp('created_at');
        });

        // Templates are added here for databases migrated before Sprint 8; a fresh database already has them.
        foreach (['idea_nda', 'idea_agreement'] as $key) {
            if (DB::table('legal_templates')->where('key', $key)->exists()) {
                continue;
            }
            [$title, $description] = LegalDefaults::TEMPLATES[$key];
            $id = DB::table('legal_templates')->insertGetId(['key' => $key, 'title' => $title, 'description' => $description, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('legal_template_versions')->insert(['legal_template_id' => $id, 'version' => 1, 'body' => LegalDefaults::body($key), 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('idea_offer_messages');
        Schema::dropIfExists('idea_offers');
        Schema::dropIfExists('idea_unlocks');
        Schema::dropIfExists('idea_buyer_profiles');
        Schema::dropIfExists('ideas');
    }
};
