<?php

namespace App\Modules\Ecosystem\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Staff verify organisations (CIPC or NPO number) before their branded page publishes. */
class OrganisationVerificationController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/organisations', [
            'organisations' => Organisation::orderByRaw('verified_at is not null')->latest()->limit(200)->get()->map(fn (Organisation $o): array => [
                'slug' => $o->slug, 'name' => $o->name, 'type' => $o->type->label(), 'registration' => $o->registration_number,
                'licence' => $o->licence, 'verified' => $o->verified_at !== null, 'created' => $o->created_at?->diffForHumans(),
            ]),
        ]);
    }

    public function verify(Organisation $organisation): RedirectResponse
    {
        Gate::authorize('staff');
        $organisation->update(['verified_at' => $organisation->verified_at ?? now()]);
        app(RecordAuditEvent::class)->handle('organisation.verified', $organisation);
        foreach ($organisation->members()->wherePivot('role', 'admin')->get() as $admin) {
            /** @var User $admin */
            app(Notifier::class)->send($admin, Category::Account, $organisation->name.' is verified', 'Your branded page is now public.', '/o/'.$organisation->slug, 'View page');
        }

        return back();
    }
}
