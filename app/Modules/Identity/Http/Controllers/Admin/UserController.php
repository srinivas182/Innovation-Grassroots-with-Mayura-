<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\RoleGrantRequest;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Models\AuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** PT-08 Users, roles and permissions. Administrators only; every change is audited. */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('admin');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'status' => ['nullable', Rule::enum(AccountStatus::class)],
        ]);

        $users = User::query()
            ->when($filters['q'] ?? null, function ($query, string $q): void {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
                $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('mobile', 'like', $like));
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->role($role))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->with('roles:id,name')->orderBy('name')->paginate(25)->withQueryString();

        return Inertia::render('admin/users/index', [
            'users' => $users->through(fn (User $u): array => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'mobile' => $u->mobile, 'roles' => $u->roleNames(),
                'status' => $u->status->value, 'verified' => $u->verified_at !== null,
            ]),
            'filters' => $filters + ['q' => null, 'role' => null, 'status' => null],
            'roles' => array_map(fn (Role $r): string => $r->value, Role::cases()),
            'statuses' => array_map(fn (AccountStatus $s): string => $s->value, AccountStatus::cases()),
            'pending' => $this->pending($this->user($request)),
        ]);
    }

    public function show(Request $request, User $user): Response
    {
        Gate::authorize('admin');

        return Inertia::render('admin/users/show', [
            'person' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'mobile' => $user->mobile, 'roles' => $user->roleNames(),
                'status' => $user->status->value, 'verified' => $user->verified_at !== null, 'joined' => $user->created_at?->format('j M Y'),
                'suspensionReason' => $user->suspension_reason, 'isSelf' => $user->is($request->user()),
            ],
            'roles' => array_map(fn (Role $r): string => $r->value, Role::cases()),
            'pendingRoles' => RoleGrantRequest::where('user_id', $user->id)->where('status', 'pending')->pluck('role'),
            'history' => AuditEvent::with('actor:id,name')
                ->where(fn ($q) => $q->where(fn ($s) => $s->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id))->orWhere('actor_id', $user->id))
                ->latest('id')->limit(30)->get()->map(fn (AuditEvent $e): array => [
                    'id' => $e->id, 'action' => $e->action, 'actor' => $e->actor?->name, 'at' => $e->created_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'),
                    'before' => $e->before, 'after' => $e->after,
                ]),
        ]);
    }

    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('admin');
        $admin = $this->user($request);
        $data = $request->validate(['roles' => ['present', 'array'], 'roles.*' => [Rule::enum(Role::class)]]);
        $wanted = array_values(array_unique($data['roles']));
        $current = $user->roleNames();

        if ($user->is($admin) && in_array('admin', $current, true) && ! in_array('admin', $wanted, true)) {
            return back()->withErrors(['roles' => 'You cannot remove your own administrator role. Ask another administrator.']);
        }

        // Sensitive roles wait for a second administrator.
        $requested = [];
        foreach (array_diff(array_intersect($wanted, RoleGrantRequest::SENSITIVE), $current) as $role) {
            RoleGrantRequest::firstOrCreate(['user_id' => $user->id, 'role' => $role, 'status' => 'pending'], ['requested_by' => $admin->id]);
            $requested[] = $role;
        }
        $direct = array_values(array_diff($wanted, $requested));

        $user->syncRoles($direct);
        app(RecordAuditEvent::class)->handle('user.roles_changed', $user, ['roles' => $current], ['roles' => $direct, 'awaiting_approval' => $requested]);

        foreach ($requested as $role) {
            foreach (User::role('admin')->where('users.id', '!=', $admin->id)->get() as $other) {
                app(Notifier::class)->send($other, Category::Account, 'Approve '.$role.' role for '.$user->name, 'Requested by '.$admin->name.'.', '/admin/users', 'Review', urgent: true);
            }
        }

        return back()->with('status', $requested === [] ? 'roles-saved' : 'roles-awaiting-approval');
    }

    public function decideGrant(Request $request, RoleGrantRequest $grant): RedirectResponse
    {
        Gate::authorize('admin');
        $admin = $this->user($request);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'decline'])]]);
        abort_unless($grant->status === 'pending', 422);

        if ($grant->requested_by === $admin->id || $grant->user_id === $admin->id) {
            return back()->withErrors(['grant' => 'A different administrator must approve this.']);
        }

        DB::transaction(function () use ($grant, $admin, $data): void {
            $grant->update(['status' => $data['decision'] === 'approve' ? 'approved' : 'declined', 'decided_by' => $admin->id, 'decided_at' => now()]);
            if ($data['decision'] === 'approve') {
                $grant->user->assignRole($grant->role);
            }
        });
        app(RecordAuditEvent::class)->handle('user.role_grant_'.$grant->status, $grant->user, [], ['role' => $grant->role, 'requested_by' => $grant->requested_by]);

        return back();
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('admin');
        abort_if($user->is($request->user()), 422, 'You cannot suspend yourself.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $before = ['status' => $user->status->value];

        $user->forceFill(['status' => AccountStatus::Suspended, 'suspension_reason' => $data['reason'], 'suspended_at' => now()])->save();
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
        app(RecordAuditEvent::class)->handle('user.suspended', $user, $before, ['status' => 'suspended', 'reason' => $data['reason']]);

        return back();
    }

    public function restore(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('admin');
        abort_unless($user->status === AccountStatus::Suspended, 422);
        $user->forceFill(['status' => AccountStatus::Active, 'suspension_reason' => null, 'suspended_at' => null])->save();
        app(RecordAuditEvent::class)->handle('user.restored', $user, ['status' => 'suspended'], ['status' => 'active']);
        app(Notifier::class)->send($user, Category::Account, 'Your account is active again', null, '/dashboard', 'Open');

        return back();
    }

    /** @return list<array{id: int, user: string, userId: int, role: string, requestedBy: string, mine: bool}> */
    private function pending(User $admin): array
    {
        return RoleGrantRequest::with(['user:id,name', 'requester:id,name'])->where('status', 'pending')->latest('id')->get()
            ->map(fn (RoleGrantRequest $g): array => [
                'id' => $g->id, 'user' => $g->user->name, 'userId' => $g->user_id, 'role' => $g->role,
                'requestedBy' => $g->requester->name, 'mine' => $g->requested_by === $admin->id,
            ])->values()->all();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
