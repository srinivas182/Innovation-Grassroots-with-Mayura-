<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5-C: watchlists, the investor's answer about links to a venture, and a fuller NDA and download record. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watchlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'venture_id']);
        });

        // Before opening a pitch an investor says whether they are linked to the venture or its founders.
        Schema::create('pitch_link_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->boolean('linked');
            $table->foreignId('conflict_declaration_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('answered_at');

            $table->unique(['user_id', 'venture_id']);
        });

        Schema::table('nda_acceptances', function (Blueprint $table) {
            $table->text('nda_text')->nullable()->after('nda_hash');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('code_channel', 20)->nullable();
        });

        Schema::table('document_views', function (Blueprint $table) {
            $table->string('file_name', 255)->nullable();
            $table->boolean('watermarked')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('document_views', fn (Blueprint $table) => $table->dropColumn(['file_name', 'watermarked']));
        Schema::table('nda_acceptances', fn (Blueprint $table) => $table->dropColumn(['nda_text', 'ip_address', 'user_agent', 'code_channel']));
        Schema::dropIfExists('pitch_link_answers');
        Schema::dropIfExists('watchlist_items');
    }
};
