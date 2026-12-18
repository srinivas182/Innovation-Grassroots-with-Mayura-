<?php

use App\Modules\Platform\Legal\LegalDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** S22.2 Pilot agreement: payment per milestone, the signed agreement, and the template. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pilot_milestones', function (Blueprint $table) {
            $table->unsignedBigInteger('payment')->nullable()->after('due_on');
        });
        Schema::table('pilots', function (Blueprint $table) {
            $table->foreignId('agreement_document_id')->nullable()->after('comment')->constrained('legal_documents')->nullOnDelete();
            $table->boolean('agreement_required')->default(true)->after('agreement_document_id');
        });
        // Pilots that started before agreements existed carry on without one.
        DB::table('pilots')->update(['agreement_required' => false]);

        if (! DB::table('legal_templates')->where('key', 'pilot_agreement')->exists()) {
            [$title, $description] = LegalDefaults::TEMPLATES['pilot_agreement'];
            $id = DB::table('legal_templates')->insertGetId(['key' => 'pilot_agreement', 'title' => $title, 'description' => $description, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('legal_template_versions')->insert(['legal_template_id' => $id, 'version' => 1, 'body' => LegalDefaults::body('pilot_agreement'), 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('pilots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agreement_document_id');
            $table->dropColumn('agreement_required');
        });
        Schema::table('pilot_milestones', function (Blueprint $table) {
            $table->dropColumn('payment');
        });
        $id = DB::table('legal_templates')->where('key', 'pilot_agreement')->value('id');
        if ($id !== null) {
            DB::table('legal_template_versions')->where('legal_template_id', $id)->delete();
            DB::table('legal_templates')->where('id', $id)->delete();
        }
    }
};
