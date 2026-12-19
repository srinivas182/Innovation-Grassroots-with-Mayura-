<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** QA GE-039 Course summaries said "Six short lessons" while the courses have seven: say "Short lessons" so the count cannot drift again. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('courses')->where('summary', 'like', 'Six short lessons%')->get(['id', 'summary'])
            ->each(fn ($c) => DB::table('courses')->where('id', $c->id)->update(['summary' => 'Short lessons'.substr((string) $c->summary, strlen('Six short lessons'))]));
    }

    public function down(): void
    {
        // Copy only; nothing to undo.
    }
};
