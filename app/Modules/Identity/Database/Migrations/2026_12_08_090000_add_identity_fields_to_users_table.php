<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('mobile', 20)->nullable()->unique()->after('email');
            $table->timestamp('mobile_verified_at')->nullable()->after('mobile');
            $table->date('date_of_birth')->nullable()->after('mobile_verified_at');
            $table->string('status', 20)->default('active')->index()->after('date_of_birth');
            $table->string('active_role', 30)->nullable()->after('status');
            $table->boolean('two_step_enabled')->default(false)->after('active_role');
            $table->boolean('low_data_mode')->default(false)->after('two_step_enabled');
            $table->string('preferred_channel', 10)->default('whatsapp')->after('low_data_mode');
            $table->string('invitation_code', 40)->nullable()->after('preferred_channel');
            $table->timestamp('terms_accepted_at')->nullable()->after('invitation_code');
        });

        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('headline', 120)->nullable();
            $table->text('bio')->nullable();
            $table->string('province', 40)->nullable();
            $table->json('languages')->nullable();
            $table->json('interests')->nullable();
            $table->json('skills')->nullable();
            $table->json('expertise')->nullable();
            $table->json('sectors')->nullable();
            $table->string('organisation_type', 40)->nullable();
            $table->string('organisation_name')->nullable();
            $table->json('completed_steps')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('one_time_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20);
            $table->string('channel', 10);
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('one_time_codes');
        Schema::dropIfExists('profiles');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['mobile']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'mobile', 'mobile_verified_at', 'date_of_birth', 'status', 'active_role', 'two_step_enabled',
                'low_data_mode', 'preferred_channel', 'invitation_code', 'terms_accepted_at',
            ]);
        });
    }
};
