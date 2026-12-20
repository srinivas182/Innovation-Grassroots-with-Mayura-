<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** QA E2E-07 The Corporate challenge plan grants the "corporate" licence; unpaid corporates and municipalities move onto it. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('plans')->where('key', 'corporate_challenges')->whereNull('licence')->update(['licence' => 'corporate']);
        DB::table('organisations')->whereIn('type', ['corporate', 'municipality'])->where('licence', 'starter')
            ->where('licence_status', '!=', 'active')->update(['licence' => 'corporate']);
    }

    public function down(): void
    {
        DB::table('plans')->where('key', 'corporate_challenges')->where('licence', 'corporate')->update(['licence' => null]);
    }
};
