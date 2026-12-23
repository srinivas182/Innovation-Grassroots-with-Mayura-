<?php

use App\Models\User;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Support\MentorVetting;
use Illuminate\Database\Migrations\Migration;

/** QA 23 Dec: mentors fill one profile. Existing mentor profiles complete the account profile, as new saves now do. */
return new class extends Migration
{
    public function up(): void
    {
        MentorProfile::query()->whereNotNull('bio')->each(function (MentorProfile $m): void {
            $user = User::find($m->user_id);
            if ($user !== null) {
                MentorVetting::fillAccountProfile($user, $m);
            }
        });
    }

    public function down(): void {}
};
