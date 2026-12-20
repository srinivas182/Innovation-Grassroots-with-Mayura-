<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Rewards\AmbassadorRewards;
use App\Modules\Ecosystem\Rewards\ChapterReward;
use App\Modules\Ecosystem\Rewards\Escrow\PayoutEscrows;
use App\Modules\Ecosystem\Rewards\PayoutDetail;
use App\Modules\Ecosystem\Rewards\PayoutLine;
use App\Modules\Ecosystem\Rewards\PayoutRun;
use App\Modules\Ecosystem\Sponsors\Sponsors;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Support\Excel\XlsxWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S22.4 Sponsor-funded ambassador rewards: chapter settings, payout details, and the monthly runs staff approve. */
class AmbassadorRewardsController extends Controller
{
    public function settings(Request $request, Organisation $organisation): RedirectResponse
    {
        $user = $this->chapterAdmin($request, $organisation);
        $settings = AmbassadorRewards::settings($organisation);
        // S23.2 With a linked sponsor organisation, the sponsor sets the switch, rate and cap; the chapter keeps the default payout.
        if ($settings->sponsor_organisation_id !== null) {
            $data = $request->validate(['default_method' => ['required', Rule::in(array_keys(ChapterReward::METHODS))]]);
            $settings->fill(['default_method' => $data['default_method'], 'updated_by' => $user->id])->save();
            app(RecordAuditEvent::class)->handle('chapter.rewards_updated', $organisation, [], $settings->only(['default_method']));

            return back()->with('status', 'rewards-saved');
        }
        $data = $request->validate([
            'enabled' => ['required', 'boolean'], 'sponsor_name' => ['required_if:enabled,true', 'nullable', 'string', 'max:160'],
            'sponsor_email' => ['nullable', 'email', 'max:160'], 'rand_per_point' => ['required', 'numeric', 'min:0', 'max:100'],
            'monthly_cap' => ['required', 'integer', 'min:0', 'max:20000'], 'default_method' => ['required', Rule::in(array_keys(ChapterReward::METHODS))],
        ], ['sponsor_name.required_if' => 'Name who funds the rewards: the institution or a sponsor.']);
        $settings->fill([
            'enabled' => (bool) $data['enabled'], 'sponsor_name' => $data['sponsor_name'] ?? null, 'sponsor_email' => $data['sponsor_email'] ?? null,
            'cents_per_point' => (int) round(((float) $data['rand_per_point']) * 100), 'monthly_cap' => (int) $data['monthly_cap'],
            'default_method' => $data['default_method'], 'updated_by' => $user->id,
        ])->save();
        app(RecordAuditEvent::class)->handle('chapter.rewards_updated', $organisation, [], $settings->only(['enabled', 'sponsor_name', 'cents_per_point', 'monthly_cap', 'default_method']));

        return back()->with('status', 'rewards-saved');
    }

    public function details(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(ReferralCode::where('user_id', $user->id)->whereNotNull('organisation_id')->exists(), 403);
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(ChapterReward::METHODS))],
            'holder' => ['required_if:method,eft', 'nullable', 'string', 'max:120'], 'bank' => ['required_if:method,eft', 'nullable', 'string', 'max:80'],
            'account' => ['nullable', 'regex:/^\d{6,16}$/'], 'branch' => ['nullable', 'regex:/^\d{6}$/'],
            'share_with_sponsor' => ['sometimes', 'boolean'],
        ], ['account.regex' => 'Use 6 to 16 digits.', 'branch.regex' => 'Use the 6-digit branch code.']);
        $detail = PayoutDetail::firstOrNew(['user_id' => $user->id]);
        $bank = $detail->bank ?? [];
        if ($data['method'] === 'eft') {
            if (blank($data['account'] ?? null) && blank($bank['account'] ?? null)) {
                return back()->withErrors(['account' => 'Add your account number.']);
            }
            // A masked number left untouched keeps the saved one.
            $bank = ['holder' => (string) $data['holder'], 'bank' => (string) $data['bank'], 'account' => blank($data['account'] ?? null) ? (string) ($bank['account'] ?? '') : (string) $data['account'], 'branch' => (string) ($data['branch'] ?? ($bank['branch'] ?? ''))];
        }
        // S23.2 Agreeing to share name and results with the sponsor; unticking withdraws it.
        $share = $request->has('share_with_sponsor') ? ($request->boolean('share_with_sponsor') ? ($detail->share_with_sponsor_at ?? now()) : null) : $detail->share_with_sponsor_at;
        $detail->fill(['method' => $data['method'], 'bank' => $bank === [] ? null : $bank, 'share_with_sponsor_at' => $share])->save();
        app(RecordAuditEvent::class)->handle('ambassador.payout_details_updated', $user, [], ['method' => $data['method'], 'shares_with_sponsor' => $share !== null]);

        return back()->with('status', 'payout-details-saved');
    }

    public function index(Request $request): Response
    {
        Gate::authorize('staff');
        $runs = PayoutRun::with('organisation:id,name,slug')->latest('month')->latest('id')->limit(60)->get();
        $selected = $request->integer('run') > 0 ? PayoutRun::with(['organisation:id,name,slug', 'lines.user:id,name,mobile'])->find($request->integer('run')) : null;

        return Inertia::render('admin/ambassador-payouts', [
            'runs' => $runs->map(fn (PayoutRun $r): array => ['id' => $r->id, 'chapter' => $r->organisation->name, 'month' => $r->label(), 'status' => $r->status,
                'statusLabel' => PayoutRun::STATUSES[$r->status] ?? $r->status, 'total' => $r->total, 'sponsor' => $r->sponsor_name]),
            'escrow' => PayoutEscrows::driver()?->name(),
            'run' => $selected === null ? null : [
                'id' => $selected->id, 'chapter' => $selected->organisation->name, 'month' => $selected->label(), 'status' => $selected->status, 'total' => $selected->total,
                'sponsor' => $selected->sponsor_name, 'rate' => $selected->cents_per_point / 100, 'cap' => $selected->monthly_cap,
                'statusLabel' => PayoutRun::STATUSES[$selected->status] ?? $selected->status, 'linked' => $selected->sponsor_organisation_id !== null,
                'funding' => $selected->funding, 'escrowReference' => $selected->escrow_reference, 'declinedReason' => $selected->declined_reason,
                'approvedBySponsor' => $selected->sponsor_approved_at === null ? null : ($selected->auto_approved ? 'Approved automatically' : 'Approved by '.User::find($selected->sponsor_approved_by)?->name).' on '.$selected->sponsor_approved_at->format('j M Y'),
                'fundedAt' => $selected->funded_at?->format('j M Y'),
                'lines' => $selected->lines->map(fn (PayoutLine $l): array => [
                    'id' => $l->id, 'name' => $l->user->name, 'signups' => $l->signups, 'courses' => $l->courses, 'events' => $l->events, 'points' => $l->points,
                    'amount' => $l->amount, 'capped' => $l->capped, 'method' => ChapterReward::METHODS[$l->method] ?? $l->method, 'status' => $l->status,
                    'statusLabel' => PayoutLine::STATUSES[$l->status] ?? $l->status, 'reference' => $l->reference, 'note' => $l->note,
                    'bank' => $l->method === 'eft' ? PayoutDetail::where('user_id', $l->user_id)->first()?->maskedAccount() : null,
                ])->values(),
            ],
            'chapters' => Organisation::where('type', OrganisationType::CampusChapter)->whereIn('id', ChapterReward::where('enabled', true)->select('organisation_id'))->orderBy('name')->get(['slug', 'name']),
            // QA E2E-58 Each ambassador's points so far this month and last month, before the run is drafted.
            'balances' => Organisation::where('type', OrganisationType::CampusChapter)->orderBy('name')->get()->flatMap(function (Organisation $c): array {
                $now = now('Africa/Johannesburg');
                $rows = [];
                foreach (ReferralCode::with('user:id,name')->where('organisation_id', $c->id)->get() as $code) {
                    $current = AmbassadorRewards::monthPoints($c, $code->user_id, $now->copy()->startOfMonth(), $now->copy()->endOfMonth());
                    $last = AmbassadorRewards::monthPoints($c, $code->user_id, $now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth());
                    $rows[] = ['chapter' => $c->name, 'name' => $code->user->name ?? 'Ambassador', 'thisMonth' => $current['points'], 'lastMonth' => $last['points']];
                }

                return $rows;
            })->values(),
            // S23.2 Which sponsor organisation funds each chapter.
            'links' => Organisation::where('type', OrganisationType::CampusChapter)->orderBy('name')->get(['id', 'slug', 'name'])->map(function (Organisation $c): array {
                $settings = ChapterReward::with('sponsor:id,slug,name')->where('organisation_id', $c->id)->first();

                return ['slug' => $c->slug, 'name' => $c->name, 'sponsor' => $settings?->sponsor?->slug, 'sponsorName' => $settings?->sponsor->name ?? $settings?->sponsor_name,
                    'enabled' => (bool) $settings?->enabled];
            })->values(),
            'sponsorOptions' => Organisation::whereNotNull('verified_at')->where('type', '!=', OrganisationType::CampusChapter->value)->orderBy('name')->get(['slug', 'name', 'type'])
                ->map(fn (Organisation $o): array => ['slug' => $o->slug, 'name' => $o->name.' ('.$o->type->label().')'])->values(),
            'isAdmin' => $this->user($request)->can('admin'),
        ]);
    }

    public function build(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['organisation' => ['required', 'string'], 'month' => ['required', 'date_format:Y-m', 'before:'.now()->format('Y-m-01')]],
            ['month.before' => 'Choose a month that has ended.']);
        $chapter = Organisation::where('slug', $data['organisation'])->firstOrFail();
        $run = AmbassadorRewards::buildRun($chapter, $data['month']);
        if ($run === null) {
            return back()->withErrors(['month' => 'Rewards are off for this chapter, or that month already has a run.']);
        }

        return to_route('ecosystem.admin.ambassador-payouts', ['run' => $run->id]);
    }

    public function hold(Request $request, PayoutLine $line): RedirectResponse
    {
        Gate::authorize('staff');
        abort_unless($line->run->status === 'draft' && in_array($line->status, ['pending', 'held'], true), 409);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $line->update(['status' => $line->status === 'held' ? 'pending' : 'held', 'note' => $data['note'] ?? $line->note]);

        return back();
    }

    public function approve(Request $request, PayoutRun $run): RedirectResponse
    {
        Gate::authorize('admin');
        // S23.3 A sponsor organisation's run needs its approval too: staff check it, then it goes to the sponsor.
        if ($run->sponsor_organisation_id !== null) {
            AmbassadorRewards::check($run, $this->user($request));
            $run->refresh();

            return back()->with('status', match ($run->status) {
                'awaiting_funds' => 'Checked and approved automatically by the sponsor. Waiting for its payment into escrow.',
                'approved', 'completed' => 'Checked and approved automatically by the sponsor.',
                default => 'Checked. Sent to the sponsor for approval.',
            });
        }
        AmbassadorRewards::approve($run, $this->user($request));

        return back()->with('status', 'Approved. Airtime and data are sent; EFT lines wait for the sponsor\'s payment.');
    }

    /** S23.3 Staff release a funded escrow run to the ambassadors. */
    public function release(Request $request, PayoutRun $run): RedirectResponse
    {
        Gate::authorize('admin');
        AmbassadorRewards::release($run, $this->user($request));

        return back()->with('status', 'Released. The escrow partner pays each ambassador; they have been told.');
    }

    public function reopen(Request $request, PayoutRun $run): RedirectResponse
    {
        Gate::authorize('admin');
        AmbassadorRewards::reopen($run, $this->user($request));

        return back()->with('status', 'Reopened as a draft. Change it and check it again.');
    }

    public function paid(Request $request, PayoutLine $line): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['reference' => ['required', 'string', 'max:120']], ['reference.required' => 'Give the sponsor\'s payment reference.']);
        AmbassadorRewards::markPaid($line, $data['reference'], $this->user($request));

        return back();
    }

    /** The sponsor's monthly statement (and the institution's copy). */
    public function statement(Request $request, PayoutRun $run): HttpResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('staff') || $run->organisation->isAdmin($user) || ($run->sponsor !== null && Sponsors::for($user)->contains('id', $run->sponsor->id)), 403);
        $rows = $run->lines()->with('user:id,name')->get()->map(fn (PayoutLine $l): array => [
            $l->user->name, $l->signups, $l->courses, $l->events, $l->points, $l->amount, $l->capped ? 'Yes' : 'No', ChapterReward::METHODS[$l->method] ?? $l->method,
            PayoutLine::STATUSES[$l->status] ?? $l->status, $l->reference,
        ])->all();
        $rows[] = ['Total', '', '', '', '', $run->total, '', '', '', ''];
        [$bytes, $headers] = (new XlsxWriter)
            ->sheet('Payouts', ['Ambassador', 'Verified sign-ups', 'Courses finished', 'Events attended', 'Points', 'Rand', 'Capped', 'Paid as', 'Status', 'Reference'], $rows)
            ->download(str($run->organisation->name)->slug().'-ambassador-payouts-'.$run->month.'.xlsx');

        return response($bytes, 200, $headers);
    }

    /** S23.2 Links a sponsor organisation to a chapter's rewards (or unlinks it). Its administrators then fund it from the sponsor portal. */
    public function link(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['chapter' => ['required', 'string'], 'sponsor' => ['nullable', 'string']]);
        $chapter = Organisation::where('slug', $data['chapter'])->where('type', OrganisationType::CampusChapter->value)->firstOrFail();
        $sponsor = blank($data['sponsor'] ?? null) ? null : Organisation::where('slug', $data['sponsor'])->whereNotNull('verified_at')->firstOrFail();
        abort_if($sponsor?->type === OrganisationType::CampusChapter, 422);
        $settings = AmbassadorRewards::settings($chapter);
        $before = ['sponsor' => $settings->sponsor_organisation_id];
        $settings->fill(['sponsor_organisation_id' => $sponsor?->id, 'sponsor_name' => $sponsor !== null ? $sponsor->name : $settings->sponsor_name,
            'updated_by' => $this->user($request)->id])->save();
        app(RecordAuditEvent::class)->handle('chapter.sponsor_linked', $chapter, $before, ['sponsor' => $sponsor?->id]);
        if ($sponsor !== null) {
            foreach ($sponsor->members()->wherePivot('role', 'admin')->get() as $admin) {
                app(Notifier::class)->send($admin, Category::Account, $sponsor->name.' now funds '.$chapter->name.'\'s ambassadors',
                    'Set the rand per point and monthly cap, and switch funding on, in the sponsor portal.', '/sponsor?o='.$sponsor->slug, 'Open the sponsor portal');
            }
        }

        return back()->with('status', $sponsor === null ? 'Sponsor removed.' : $sponsor->name.' linked to '.$chapter->name.'.');
    }

    private function chapterAdmin(Request $request, Organisation $organisation): User
    {
        $user = $this->user($request);
        abort_unless($organisation->type === OrganisationType::CampusChapter && ($organisation->isAdmin($user) || $user->can('staff')), 403);

        return $user;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
