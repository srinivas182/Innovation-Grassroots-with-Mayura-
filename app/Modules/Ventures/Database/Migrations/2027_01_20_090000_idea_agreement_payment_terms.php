<?php

declare(strict_types=1);

use App\Modules\Platform\Legal\LegalDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The first idea agreement said "No money is paid through the platform" while its payment terms
 * send the price and commission to escrow. Adds version 2 with the corrected clauses, but only
 * where the current version is still the untouched default: an administrator's own edits stay.
 */
return new class extends Migration
{
    private const OLD_CLAUSE = 'No money is paid through the platform.';

    public function up(): void
    {
        $template = DB::table('legal_templates')->where('key', 'idea_agreement')->first();
        if ($template === null) {
            return;
        }
        $current = DB::table('legal_template_versions')->where('legal_template_id', $template->id)->orderByDesc('version')->first();
        if ($current === null || ! str_contains((string) $current->body, self::OLD_CLAUSE) || $current->reviewed_at !== null) {
            return;
        }
        DB::table('legal_template_versions')->insert([
            'legal_template_id' => $template->id, 'version' => $current->version + 1,
            'body' => LegalDefaults::body('idea_agreement'), 'created_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Versions are an audit trail: signed documents point at them, so none is removed.
    }
};
