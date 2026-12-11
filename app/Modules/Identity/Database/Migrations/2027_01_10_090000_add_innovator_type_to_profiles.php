<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S19.1 Students and innovators: a university student (institution, year) or a community innovator. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('innovator_type', 20)->nullable()->after('organisation_name');
            $table->string('institution', 160)->nullable()->after('innovator_type');
            $table->unsignedTinyInteger('study_year')->nullable()->after('institution');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(['innovator_type', 'institution', 'study_year']);
        });
    }
};
