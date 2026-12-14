<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\CohortParticipant;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Programme;
use App\Modules\Ecosystem\Support\Licences;
use App\Modules\Ecosystem\Support\Seo;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Enums\Role;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Ai\DashboardCopilot;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** SO-01 registration and licence, SO-02 dashboard, SO-03 branded page. */
class OrganisationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('organisations/index', [
            'organisations' => $user->organisations()->get()->map(fn (Organisation $o): array => [
                'slug' => $o->slug, 'name' => $o->name, 'type' => $o->type->label(), 'verified' => $o->verified_at !== null,
                'role' => $o->getRelationValue('pivot')?->role,
                // Ambassadors are members but not administrators: their page is the chapter, not the dashboard.
                'href' => $o->getRelationValue('pivot')?->role === 'ambassador' ? '/organisations/'.$o->slug.'/chapter' : '/organisations/'.$o->slug,
            ]),
            'types' => array_map(fn (OrganisationType $t): array => ['value' => $t->value, 'label' => $t->label()], OrganisationType::cases()),
            'provinces' => Province::options(),
            'licences' => Licences::all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $this->validateDetails($request, true);

        $organisation = DB::transaction(function () use ($user, $data, $request): Organisation {
            $organisation = Organisation::create(array_diff_key($data, ['logo' => true]) + [
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)), 'created_by' => $user->id,
            ]);
            $this->storeLogo($request, $organisation);
            $organisation->members()->attach($user->id, ['role' => 'admin']);
            $this->grantRole($user);

            return $organisation;
        });

        foreach (User::role(['moderator', 'admin'])->get() as $staff) {
            app(Notifier::class)->send($staff, Category::Account, 'New organisation to verify: '.$organisation->name, $organisation->type->label(), '/admin/organisations', 'Review');
        }

        return to_route('ecosystem.organisations.dashboard', $organisation);
    }

    public function dashboard(Request $request, Organisation $organisation): Response
    {
        $this->authorizeAdmin($request, $organisation);
        $programmes = $organisation->programmes()->with('cohorts')->get();
        $cohortIds = $programmes->flatMap(fn (Programme $p) => $p->cohorts->pluck('id'));
        $teamIds = DB::table('cohort_teams')->whereIn('cohort_id', $cohortIds)->pluck('team_id');
        $licence = Licences::get($organisation->licence);

        /** @var User $viewer */
        $viewer = $request->user();

        return Inertia::render('organisations/dashboard', [
            'briefing' => DashboardCopilot::allowed($viewer, 'organisation') ? DashboardCopilot::state($viewer, 'organisation') : null,
            'organisation' => $organisation->only(['slug', 'name', 'tagline', 'about', 'registration_number', 'province', 'website', 'contact_email', 'licence', 'licence_status']) + [
                'type' => $organisation->type->value, 'typeLabel' => $organisation->type->label(), 'verified' => $organisation->verified_at !== null, 'logoUrl' => $organisation->logoUrl(),
            ],
            'licence' => $licence + ['key' => $organisation->licence],
            'stats' => [
                'programmes' => $programmes->count(),
                'cohorts' => $cohortIds->count(),
                'participants' => CohortParticipant::whereIn('cohort_id', $cohortIds)->count(),
                'joined' => CohortParticipant::whereIn('cohort_id', $cohortIds)->where('status', 'joined')->count(),
                'teams' => $teamIds->unique()->count(),
                'mentored' => Mentorship::whereIn('team_id', $teamIds)->where('status', 'active')->distinct()->count('team_id'),
            ],
            'programmes' => $programmes->map(fn (Programme $p): array => [
                'id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'published' => $p->published,
                'cohorts' => $p->cohorts->map(fn (Cohort $c): array => ['id' => $c->id, 'name' => $c->name, 'startsOn' => $c->starts_on?->toDateString(), 'participants' => $c->participants()->count()]),
            ]),
            'admins' => $organisation->members()->wherePivot('role', 'admin')->get(['users.id', 'name', 'email']),
            'types' => array_map(fn (OrganisationType $t): array => ['value' => $t->value, 'label' => $t->label()], OrganisationType::cases()),
            'provinces' => Province::options(),
            'licences' => Licences::all(),
        ]);
    }

    public function update(Request $request, Organisation $organisation): RedirectResponse
    {
        $this->authorizeAdmin($request, $organisation);
        $data = $this->validateDetails($request, false);
        $organisation->update(array_diff_key($data, ['logo' => true]));
        $this->storeLogo($request, $organisation);

        return back()->with('status', 'organisation-saved');
    }

    public function addAdmin(Request $request, Organisation $organisation): RedirectResponse
    {
        $this->authorizeAdmin($request, $organisation);
        $data = $request->validate(['email' => ['required', 'email', Rule::exists('users', 'email')]], ['email.exists' => 'Ask them to create a free account first, then add them here.']);
        $person = User::where('email', $data['email'])->firstOrFail();
        $organisation->members()->syncWithoutDetaching([$person->id => ['role' => 'admin']]);
        $this->grantRole($person);
        app(RecordAuditEvent::class)->handle('organisation.admin_added', $organisation, [], ['user' => $person->id]);
        app(Notifier::class)->send($person, Category::Account, 'You are now an administrator of '.$organisation->name, null, '/organisations/'.$organisation->slug, 'Open');

        return back();
    }

    /** SO-03 Branded page: public once staff have verified the organisation. */
    public function show(Request $request, Organisation $organisation): Response
    {
        $viewer = $request->user();
        $canPreview = $viewer instanceof User && ($organisation->isAdmin($viewer) || $viewer->can('staff'));
        abort_if($organisation->verified_at === null && ! $canPreview, 404);

        $programmes = $organisation->programmes()->where('published', true)->get();

        return Inertia::render('organisations/show', [
            'organisation' => $organisation->only(['name', 'tagline', 'about', 'website', 'contact_email']) + [
                'typeLabel' => $organisation->type->label(), 'logoUrl' => $organisation->logoUrl(), 'verified' => $organisation->verified_at !== null,
                'province' => $organisation->province !== null ? Province::tryFrom($organisation->province)?->label() : null,
            ],
            'programmes' => $programmes->map(fn (Programme $p): array => ['name' => $p->name, 'description' => $p->description]),
        ])->withViewData(['meta' => Seo::page($organisation->name, $organisation->tagline ?? $organisation->type->label().' on Grassroots Enterprise', [[
            '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $organisation->name, 'url' => url('/o/'.$organisation->slug),
            'description' => $organisation->about, 'logo' => $organisation->logoUrl(), 'sameAs' => $organisation->website !== null ? [$organisation->website] : [],
        ]])]);
    }

    /** @return array<string, mixed> */
    private function validateDetails(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::enum(OrganisationType::class)],
            'registration_number' => ['required', 'string', 'max:40', 'regex:/^(\d{4}\/\d{6}\/\d{2}|\d{3}-\d{3}\s?NPO)$/i'],
            'province' => ['nullable', Rule::enum(Province::class)],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'about' => ['nullable', 'string', 'max:3000'],
            'licence' => [$creating ? 'required' : 'sometimes', Rule::in(array_keys(Licences::all()))],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], ['registration_number.regex' => 'Use a CIPC number (2021/123456/07) or an NPO number (123-456 NPO).']);
    }

    private function storeLogo(Request $request, Organisation $organisation): void
    {
        $file = $request->file('logo');
        if ($file instanceof UploadedFile) {
            $path = $file->storeAs('logos', Str::uuid()->toString().'.'.strtolower($file->extension()), ['disk' => 'public']);
            $organisation->update(['logo_path' => $path === false ? null : $path]);
        }
    }

    private function grantRole(User $user): void
    {
        if (! $user->hasRole(Role::OrganisationAdmin->value)) {
            $user->assignRole(Role::OrganisationAdmin->value);
        }
    }

    private function authorizeAdmin(Request $request, Organisation $organisation): void
    {
        $user = $this->user($request);
        abort_unless($organisation->isAdmin($user) || $user->can('staff'), 403);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
