<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** S12.3 Investor FICA before paying into escrow, checked by the active FICA partner and recorded by staff. */
class FicaController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $check = FicaCheck::latestFor($user);

        return Inertia::render('investing/fica', [
            'identityVerified' => $user->verified_at !== null,
            'partner' => Partners::active('fica')?->name,
            'sources' => FicaCheck::SOURCES,
            'check' => $check === null ? null : [
                'status' => $check->status, 'statusLabel' => FicaCheck::STATUSES[$check->status], 'note' => $check->note,
                'submitted' => $check->created_at->toFormattedDateString(), 'expires' => $check->expires_at?->toFormattedDateString(),
                'current' => $check->isCurrent(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->hasRole('investor'), 403);
        if ($user->verified_at === null) {
            return back()->withErrors(['source_of_funds' => 'Your identity check must be approved first.']);
        }
        $latest = FicaCheck::latestFor($user);
        if ($latest !== null && ($latest->status === 'submitted' || $latest->isCurrent() && $latest->expires_at?->gt(now()->addDays(30)))) {
            return back()->withErrors(['source_of_funds' => $latest->status === 'submitted' ? 'We are still checking your last submission.' : 'Your FICA check is current.']);
        }
        $data = $request->validate([
            'source_of_funds' => ['required', Rule::in(array_keys(FicaCheck::SOURCES))],
            'source_details' => ['required', 'string', 'min:10', 'max:2000'],
            'proof_of_address' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'declaration' => ['accepted'],
        ], ['declaration.accepted' => 'Confirm that the information is true.', 'source_details.min' => 'Tell us a little more about where the money comes from.']);
        $path = $request->file('proof_of_address')?->store('private/fica/'.$user->id, 'local');
        abort_if(! is_string($path), 500);

        $check = FicaCheck::create([
            'user_id' => $user->id, 'partner_id' => Partners::active('fica')?->id, 'source_of_funds' => $data['source_of_funds'],
            'source_details' => $data['source_details'], 'proof_of_address_path' => $path,
        ]);
        app(RecordAuditEvent::class)->handle('fica.submitted', $check);
        foreach (User::role(['admin', 'moderator'])->get() as $staff) {
            app(Notifier::class)->send($staff, Category::Funding, 'FICA check to review', $user->name.' submitted FICA. Target: 2 working days.', '/admin/fica', 'Open FICA checks');
        }

        return back()->with('status', 'fica-submitted');
    }

    public function admin(): Response
    {
        Gate::authorize('staff');
        $checks = FicaCheck::with('user:id,name,email,verified_at', 'partner:id,name')
            ->orderByRaw("case status when 'submitted' then 0 when 'more_info' then 1 else 2 end")->oldest('id')->limit(200)->get();

        return Inertia::render('admin/fica', [
            'partner' => Partners::active('fica')?->name,
            'sources' => FicaCheck::SOURCES,
            'statuses' => FicaCheck::STATUSES,
            'checks' => $checks->map(fn (FicaCheck $c): array => [
                'id' => $c->id, 'investor' => $c->user->name, 'email' => $c->user->email, 'identityVerified' => $c->user->verified_at !== null,
                'status' => $c->status, 'source' => FicaCheck::SOURCES[$c->source_of_funds] ?? $c->source_of_funds, 'details' => $c->source_details,
                'partner' => $c->partner?->name, 'reference' => $c->partner_reference, 'note' => $c->note, 'overdue' => $c->isOverdue(),
                'submitted' => $c->created_at->toFormattedDateString(), 'expires' => $c->expires_at?->toFormattedDateString(),
            ]),
        ]);
    }

    public function proof(FicaCheck $check): StreamedResponse
    {
        Gate::authorize('staff');
        app(RecordAuditEvent::class)->handle('fica.proof_viewed', $check);

        return Storage::disk('local')->download($check->proof_of_address_path, 'proof-of-address-'.$check->user_id.'.'.pathinfo($check->proof_of_address_path, PATHINFO_EXTENSION));
    }

    public function decide(Request $request, FicaCheck $check): RedirectResponse
    {
        Gate::authorize('admin');
        abort_unless(in_array($check->status, ['submitted', 'more_info'], true), 422, 'This check is already decided.');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['verified', 'more_info', 'failed'])],
            'partner_reference' => ['required_if:decision,verified', 'nullable', 'string', 'max:120'],
            'note' => [Rule::requiredIf(fn (): bool => $request->input('decision') !== 'verified'), 'nullable', 'string', 'max:1000'],
        ], ['partner_reference.required_if' => 'Add the FICA partner\'s reference for this check.', 'note.required' => 'Tell the investor what is needed or why.']);
        if ($data['decision'] === 'verified' && $check->user->verified_at === null) {
            return back()->withErrors(['decision' => 'The investor\'s identity check is not approved yet.']);
        }
        $check->update([
            'status' => $data['decision'], 'partner_reference' => $data['partner_reference'] ?? null, 'note' => $data['note'] ?? null,
            'decided_by' => $this->user($request)->id, 'decided_at' => now(), 'partner_id' => $check->partner_id ?? Partners::active('fica')?->id,
            'expires_at' => $data['decision'] === 'verified' ? now()->addMonths(FicaCheck::VALID_MONTHS) : null,
        ]);
        app(RecordAuditEvent::class)->handle('fica.'.$data['decision'], $check, [], ['reference' => $check->partner_reference]);
        app(Notifier::class)->send($check->user, Category::Funding, match ($data['decision']) {
            'verified' => 'Your FICA check is complete', 'more_info' => 'We need more information for FICA', default => 'Your FICA check was not approved',
        }, $data['note'] ?? 'You can now pay into escrow. We will ask you to confirm your details again in 12 months.', '/investor/fica', 'Open FICA', urgent: $data['decision'] !== 'verified');

        return back()->with('status', 'fica-decided');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
