<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventures', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('team_id')->constrained('users')->nullOnDelete();
            $table->string('kind', 20)->default('market_ready')->after('created_by');
            $table->string('tagline', 160)->nullable()->after('slug');
            $table->text('description')->nullable()->after('tagline');
            $table->string('legal_name')->nullable()->after('description');
            $table->string('cipc_number', 20)->nullable()->unique()->after('legal_name');
            $table->date('founded_on')->nullable()->after('cipc_number');
            $table->string('website')->nullable()->after('founded_on');
            $table->timestamp('submitted_at')->nullable()->after('status');
        });

        Schema::create('venture_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('role', 20);
            $table->boolean('is_founder')->default(false);
            $table->decimal('shareholding', 5, 2)->nullable();
            $table->timestamps();

            $table->index(['venture_id', 'user_id']);
        });

        Schema::create('data_room_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['venture_id', 'name']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->foreignId('folder_id')->nullable()->constrained('data_room_folders')->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 40);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size');
            $table->char('checksum', 64);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('data_room_folders');
        Schema::dropIfExists('venture_people');

        Schema::table('ventures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropUnique(['cipc_number']);
            $table->dropColumn(['kind', 'tagline', 'description', 'legal_name', 'cipc_number', 'founded_on', 'website', 'submitted_at']);
        });
    }
};
