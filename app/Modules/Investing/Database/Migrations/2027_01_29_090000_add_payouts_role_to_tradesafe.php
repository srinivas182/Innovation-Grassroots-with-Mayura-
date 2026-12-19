<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** S23.1 TradeSafe also holds sponsors' funds for ambassador payouts (the client's decision of 19 Dec 2026). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('investment_partners')->where('driver', 'tradesafe')->get() as $p) {
            $roles = (array) json_decode((string) $p->roles, true);
            if (! in_array('payouts', $roles, true)) {
                $roles[] = 'payouts';
                DB::table('investment_partners')->where('id', $p->id)->update(['roles' => json_encode(array_values($roles))]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('investment_partners')->where('driver', 'tradesafe')->get() as $p) {
            $roles = array_values(array_diff((array) json_decode((string) $p->roles, true), ['payouts']));
            DB::table('investment_partners')->where('id', $p->id)->update(['roles' => json_encode($roles)]);
        }
    }
};
