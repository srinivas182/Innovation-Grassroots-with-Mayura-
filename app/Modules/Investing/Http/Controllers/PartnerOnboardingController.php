<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Onboarding;
use App\Modules\Investing\Partners\PartnerApplication;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S22.3 "Become a partner" and the staff onboarding of licensed partners. */
class PartnerOnboardingController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('partners/apply', ['roles' => InvestmentPartner::ROLES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:160'], 'registration_number' => ['required', 'string', 'max:40'],
            'regulator' => ['nullable', 'string', 'max:80'], 'licence_number' => ['nullable', 'string', 'max:80'],
            'roles' => ['required', 'array', 'min:1'], 'roles.*' => [Rule::in(array_keys(InvestmentPartner::ROLES))],
            'integration' => ['required', Rule::in(['manual', 'api'])], 'fees' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'url', 'max:200'], 'contact_name' => ['required', 'string', 'max:120'],
            'contact_email' => ['required', 'email', 'max:160'], 'contact_mobile' => ['nullable', 'string', 'max:20'],
            'technical_email' => ['nullable', 'email', 'max:160'], 'message' => ['nullable', 'string', 'max:3000'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => 'Confirm that we may check the details you gave.']);
        $application = PartnerApplication::create(collect($data)->except('consent')->all() + ['status' => 'submitted']);
        app(RecordAuditEvent::class)->handle('partner_application.created', $application);
        foreach (User::role('admin')->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Funding, 'New partner application: '.$application->company_name,
                'Check the licence, company, contract, test and data-protection terms.', '/admin/partner-applications/'.$application->id, 'Open the application');
        }

        return to_route('investing.partners.apply')->with('status', 'partner-application-sent');
    }

    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/partner-applications', [
            'applications' => PartnerApplication::latest()->get()->map(fn (PartnerApplication $a): array => [
                'id' => $a->id, 'company' => $a->company_name, 'roles' => array_map(fn (string $r): string => ucfirst($r), $a->roles),
                'status' => $a->status, 'statusLabel' => PartnerApplication::STATUSES[$a->status] ?? $a->status,
                'missing' => count(Onboarding::missing($a)), 'received' => $a->created_at->toFormattedDateString(),
            ]),
        ]);
    }

    public function show(Request $request, PartnerApplication $application, DocumentStorage $storage): Response
    {
        Gate::authorize('staff');
        $user = $this->user($request);

        return Inertia::render('admin/partner-application', [
            'application' => [
                'id' => $application->id, 'company' => $application->company_name, 'registration' => $application->registration_number,
                'regulator' => $application->regulator, 'licence' => $application->licence_number,
                'roles' => array_map(fn (string $r): string => InvestmentPartner::ROLES[$r] ?? $r, $application->roles),
                'integration' => $application->integration === 'api' ? 'API' : 'Manual (their own portal)', 'fees' => $application->fees,
                'website' => $application->website, 'contact' => $application->contact_name, 'email' => $application->contact_email,
                'mobile' => $application->contact_mobile, 'technical' => $application->technical_email, 'message' => $application->message,
                'status' => $application->status, 'statusLabel' => PartnerApplication::STATUSES[$application->status] ?? $application->status,
                'received' => $application->created_at->toFormattedDateString(),
                'contract' => $application->contract === null ? null : ['name' => $application->contract->original_name, 'url' => $storage->temporaryLink($application->contract)],
                'contractSignedOn' => $application->contract_signed_on?->toDateString(), 'contractExpiresOn' => $application->contract_expires_on?->toDateString(),
                'submittedBy' => $application->submitter?->name, 'decisionNote' => $application->decision_note,
                'partnerId' => $application->investment_partner_id,
            ],
            'checks' => collect(Onboarding::CHECKS)->map(fn (string $label, string $key): array => [
                'key' => $key, 'label' => $label, 'passed' => $application->checks[$key]['passed'] ?? null,
                'note' => $application->checks[$key]['note'] ?? null, 'by' => $application->checks[$key]['by_name'] ?? null,
                'at' => isset($application->checks[$key]['at']) ? substr($application->checks[$key]['at'], 0, 10) : null,
            ])->values(),
            'missing' => Onboarding::missing($application),
            'canApprove' => $user->can('admin') && $application->status === 'awaiting_approval' && $application->submitted_by !== $user->id,
            'isAdmin' => $user->can('admin'),
        ]);
    }

    public function check(Request $request, PartnerApplication $application, string $key): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['passed' => ['required', 'boolean'], 'note' => ['required', 'string', 'max:500']],
            ['note.required' => 'Write what you checked, with a reference (for example the register link or document).']);
        Onboarding::record($application, $key, (bool) $data['passed'], $data['note'], $this->user($request));

        return back();
    }

    public function contract(Request $request, PartnerApplication $application, DocumentStorage $storage): RedirectResponse
    {
        Gate::authorize('admin');
        abort_if(in_array($application->status, ['approved', 'rejected'], true), 409);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.DocumentStorage::MAX_KILOBYTES, 'mimes:pdf'],
            'signed_on' => ['required', 'date', 'before_or_equal:today'], 'expires_on' => ['required', 'date', 'after:signed_on'],
        ]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $document = $storage->store($file, $application, $this->user($request));
        $application->update(['contract_document_id' => $document->id, 'contract_signed_on' => $data['signed_on'], 'contract_expires_on' => $data['expires_on']]);
        app(RecordAuditEvent::class)->handle('partner_application.contract', $application, [], ['expires_on' => $data['expires_on']]);

        return back();
    }

    public function submit(Request $request, PartnerApplication $application): RedirectResponse
    {
        Gate::authorize('admin');
        $problem = Onboarding::submitForApproval($application, $this->user($request));
        if ($problem !== null) {
            return back()->withErrors(['application' => $problem]);
        }
        foreach (User::role('admin')->where('users.id', '!=', $this->user($request)->id)->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Funding, 'Approve a partner: '.$application->company_name,
                'Every check passed. A second administrator approves before the partner is added.', '/admin/partner-applications/'.$application->id, 'Review and approve');
        }

        return back();
    }

    public function decide(Request $request, PartnerApplication $application): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => [Rule::requiredIf($request->input('decision') === 'reject'), 'nullable', 'string', 'max:1000']],
            ['note.required' => 'Give the reason; it is shared with the applicant.']);
        $staff = $this->user($request);
        if ($data['decision'] === 'reject') {
            Onboarding::reject($application, $staff, (string) $data['note']);

            return back();
        }
        $problem = Onboarding::approve($application, $staff, $data['note'] ?? null);
        if ($problem !== null) {
            return back()->withErrors(['application' => $problem]);
        }

        return to_route('investing.admin.partners')->with('status', $application->company_name.' was added. Switch it on and assign its roles when you are ready.');
    }

    /** Portal users: the partner's own staff, who already have accounts. */
    public function addUser(Request $request, InvestmentPartner $partner): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', $data['email'])->first();
        if ($user === null) {
            return back()->withErrors(['email' => 'No account uses this email. Ask the person to sign up first, then add them.']);
        }
        $partner->users()->syncWithoutDetaching([$user->id]);
        app(RecordAuditEvent::class)->handle('partner.portal_user_added', $partner, [], ['user' => $user->id]);
        app(Notifier::class)->send($user, Category::Funding, 'You can use the '.$partner->name.' partner portal',
            'See the payments you hold and report money received, released or refunded.', '/partner', 'Open the portal');

        return back();
    }

    public function removeUser(InvestmentPartner $partner, User $user): RedirectResponse
    {
        Gate::authorize('admin');
        $partner->users()->detach($user->id);
        app(RecordAuditEvent::class)->handle('partner.portal_user_removed', $partner, [], ['user' => $user->id]);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
