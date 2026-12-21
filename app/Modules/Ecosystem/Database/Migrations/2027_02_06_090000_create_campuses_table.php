<?php

use App\Modules\Ecosystem\Support\CampusList;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S27 Campuses for campus ambassadors: every public university campus and every public TVET college (head-office
 * campus to start; HQ adds the rest). One ambassador a campus: a campus is claimed at sign-up and becomes the
 * ambassador's once HQ verifies them. Sponsors who sign up are remembered on the profile until HQ approves them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->string('institution', 160);
            $table->string('name', 160);
            $table->string('kind', 20)->index();
            $table->string('province', 40)->index();
            $table->string('town', 80)->nullable();
            $table->unsignedSmallInteger('campuses_expected')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ambassador_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('ambassador_status', 20)->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();
            $table->unique(['institution', 'name']);
        });

        $now = now();
        $rows = [];
        foreach (CampusList::UNIVERSITIES as [$institution, $campus, $town, $province]) {
            $rows[] = ['institution' => $institution, 'name' => $campus, 'kind' => 'university', 'province' => $province, 'town' => $town,
                'campuses_expected' => null, 'active' => true, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (CampusList::TVET as [$college, $province, $town, $count]) {
            $rows[] = ['institution' => $college, 'name' => $town.' (head office)', 'kind' => 'tvet', 'province' => $province, 'town' => $town,
                'campuses_expected' => $count, 'active' => true, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('campuses')->insert($rows);

        Schema::table('profiles', function (Blueprint $table) {
            $table->string('joined_as', 30)->nullable()->after('organisation_name');
            $table->foreignId('campus_id')->nullable()->after('institution')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campus_id');
            $table->dropColumn('joined_as');
        });
        Schema::dropIfExists('campuses');
    }
};
