<?php

namespace App\Modules\Platform\Governance;

use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** POPIA section 23 (access) and section 24 (deletion) requests. */
class PopiaRequests
{
    /** Tables holding a person's data, keyed by the column that links them. */
    public const TABLES = [
        'profiles' => 'user_id', 'consents' => 'user_id', 'enrollments' => 'user_id', 'lesson_progress' => 'user_id',
        'certificates' => 'user_id', 'team_members' => 'user_id', 'mentor_applications' => 'user_id', 'mentor_profiles' => 'user_id',
        'investor_profiles' => 'user_id', 'funding_applications' => 'user_id', 'conflict_declarations' => 'user_id',
        'identity_verifications' => 'user_id', 'messages' => 'user_id', 'user_notifications' => 'user_id', 'organisation_user' => 'user_id', 'demographics' => 'user_id',
    ];

    /** Columns never included in an export. */
    public const HIDDEN = ['password', 'password_set_at', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'path', 'disk', 'provider_reference'];

    /** Builds a JSON copy of the person's data on the private disk and returns its path. */
    public function export(User $user): string
    {
        $data = ['generated_at' => now()->toIso8601String(), 'account' => $this->clean($user->getAttributes()), 'roles' => $user->roleNames()];
        foreach (self::TABLES as $table => $column) {
            if (Schema::hasTable($table)) {
                $data[$table] = DB::table($table)->where($column, $user->id)->get()->map(fn (object $row): array => $this->clean((array) $row))->all();
            }
        }

        $path = 'popia-exports/'.Str::uuid()->toString().'.json';
        Storage::disk('local')->put($path, (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        app(RecordAuditEvent::class)->handle('popia.export_prepared', $user);

        return $path;
    }

    /** Removes personal information and closes the account. Records needed for safety and the law stay, without the person's details. */
    public function anonymise(User $user): void
    {
        DB::transaction(function () use ($user): void {
            foreach (['profiles', 'demographics', 'mentor_profiles', 'investor_profiles', 'user_notifications', 'conflict_declarations'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('user_id', $user->id)->delete();
                }
            }
            $user->syncRoles([]);
            $user->forceFill([
                'name' => 'Deleted user', 'email' => 'deleted-'.$user->id.'@deleted.invalid', 'mobile' => null, 'date_of_birth' => null,
                'password' => Hash::make(Str::random(40)), 'remember_token' => null, 'status' => AccountStatus::Suspended,
                'suspension_reason' => 'Account deleted at the person\'s request (POPIA).', 'suspended_at' => now(),
            ])->save();
        });
        app(RecordAuditEvent::class)->handle('popia.account_deleted', $user);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function clean(array $row): array
    {
        return array_diff_key($row, array_flip(self::HIDDEN));
    }
}
