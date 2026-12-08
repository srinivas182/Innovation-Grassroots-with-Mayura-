<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S17.1 Each signed-in phone's push address, and whether push is on for it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->string('push_token', 200)->nullable()->index();
            $table->boolean('push_enabled')->default(true);
            $table->timestamp('push_registered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->dropIndex(['push_token']);
            $table->dropColumn(['push_token', 'push_enabled', 'push_registered_at']);
        });
    }
};
