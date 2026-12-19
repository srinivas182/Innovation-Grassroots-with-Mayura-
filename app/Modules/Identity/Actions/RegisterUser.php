<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\Consents;
use App\Modules\Identity\Support\DataConsent;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role as RoleModel;

/** Creates an account with its roles and an empty profile. Under-18s wait for guardian consent. */
class RegisterUser
{
    /**
     * @param  array{name: string, email: string, mobile: string, date_of_birth: string, password: string, roles: list<string>, preferred_channel?: string, invitation_code?: string|null, accept_data?: bool|string|int}  $data
     */
    public function handle(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $isMinor = Carbon::parse($data['date_of_birth'])->age < 18;

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'mobile' => $data['mobile'],
                'date_of_birth' => $data['date_of_birth'],
                'password' => Hash::make($data['password']),
                'status' => $isMinor ? AccountStatus::PendingGuardian : AccountStatus::Active,
                'active_role' => $data['roles'][0],
                'preferred_channel' => $data['preferred_channel'] ?? 'whatsapp',
                'invitation_code' => $data['invitation_code'] ?? null,
                'terms_accepted_at' => now(),
            ]);

            foreach ($data['roles'] as $role) {
                RoleModel::findOrCreate(Role::from($role)->value, 'web');
            }
            $user->assignRole($data['roles']);

            Profile::create(['user_id' => $user->id]);
            Consents::set($user, 'terms', true);
            Consents::set($user, 'privacy', true);
            if (! empty($data['accept_data'])) {
                DataConsent::grant($user, 'registration');
            }

            app(RecordAuditEvent::class)->handle('user.registered', $user, [], [
                'roles' => $data['roles'],
                'status' => $user->status->value,
            ]);

            return $user;
        });
    }
}
