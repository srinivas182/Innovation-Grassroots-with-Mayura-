<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventures', function (Blueprint $table) {
            $table->boolean('nda_required')->default(false)->after('website');
            $table->text('nda_text')->nullable()->after('nda_required');
        });

        Schema::table('data_room_folders', function (Blueprint $table) {
            $table->boolean('is_default')->default(false)->after('position');
        });
        DB::table('data_room_folders')->whereIn('name', ['Company', 'Financial', 'Legal', 'Intellectual property', 'Team'])->update(['is_default' => true]);

        Schema::table('documents', function (Blueprint $table) {
            $table->string('checklist_item', 40)->nullable()->after('folder_id');
        });

        Schema::create('pitches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->unique()->constrained()->cascadeOnDelete();
            foreach (['story', 'problem', 'solution', 'market', 'business_model', 'team', 'traction'] as $section) {
                $table->text($section)->nullable();
            }
            $table->string('deal_type', 20)->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->json('terms')->nullable();
            $table->json('use_of_funds')->nullable();
            $table->foreignId('deck_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->json('videos')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();
        });

        Schema::create('document_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('viewed_at');

            $table->index(['document_id', 'viewed_at']);
        });

        Schema::create('nda_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('nda_hash', 64);
            $table->timestamp('accepted_at');

            $table->unique(['venture_id', 'user_id', 'nda_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nda_acceptances');
        Schema::dropIfExists('document_views');
        Schema::dropIfExists('pitches');
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('checklist_item'));
        Schema::table('data_room_folders', fn (Blueprint $table) => $table->dropColumn('is_default'));
        Schema::table('ventures', fn (Blueprint $table) => $table->dropColumn(['nda_required', 'nda_text']));
    }
};
