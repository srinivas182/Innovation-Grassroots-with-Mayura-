<?php

use App\Modules\Mentorship\Support\MentorVetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S37 When the mentor and matching students were told the mentor is listed, so it happens once. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mentor_profiles', function (Blueprint $table): void {
            $table->timestamp('listed_announced_at')->nullable();
        });
        // Mentors already listed are not told again.
        MentorVetting::listed()->update(['listed_announced_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('mentor_profiles', function (Blueprint $table): void {
            $table->dropColumn('listed_announced_at');
        });
    }
};
