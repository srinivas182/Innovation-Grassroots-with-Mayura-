<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** S7-D Founder stories, podcasts and articles, and the quarterly SA Startup Funding Report. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('slug', 120)->unique();
            $table->string('title', 160);
            $table->string('summary', 300);
            $table->longText('body');
            $table->foreignId('venture_id')->nullable()->constrained()->nullOnDelete();
            $table->json('people')->nullable();
            $table->timestamp('people_consent_at')->nullable();
            $table->string('audio_url')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->json('faqs')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['kind', 'published_at']);
        });

        Schema::create('funding_report_editions', function (Blueprint $table) {
            $table->id();
            $table->string('quarter', 7)->unique();
            $table->text('commentary')->nullable();
            $table->json('data');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
            $table->timestamps();
        });

        DB::table('plans')->insert([
            'key' => 'funding_report', 'name' => 'SA Startup Funding Report: premium edition', 'audience' => 'funding_report', 'interval' => 'once', 'price_cents' => 250000,
            'features' => json_encode(['Every breakdown: province, sector, stage, jobs and pilots', 'CSV download', 'Access for three months, covering the quarter\'s edition']),
            'active' => true, 'sort' => 12, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('plans')->where('key', 'funding_report')->delete();
        Schema::dropIfExists('funding_report_editions');
        Schema::dropIfExists('stories');
    }
};
