<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Support\DealSettings;
use App\Modules\Investing\Support\Syndicates;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Launch\LaunchStages;
use App\Modules\Platform\Legal\LegalDefaults;
use App\Modules\Platform\Legal\Models\LegalTemplate;
use App\Modules\Platform\Legal\Models\LegalTemplateVersion;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ListingFee;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S6-C back office: the commitments switch (decision 1), legal templates (decision 2), round checks and listing fees. */
class DealAdminController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('staff');
        $tab = in_array($request->query('tab'), ['settings', 'templates', 'rounds', 'listing'], true) ? (string) $request->query('tab') : 'rounds';

        return Inertia::render('admin/deals', [
            'tab' => $tab,
            'isAdmin' => $this->user($request)->can('admin'),
            'settings' => DealSettings::all(),
            'templates' => LegalTemplate::orderBy('id')->get()->map(function (LegalTemplate $t): array {
                $v = $t->current();

                return ['key' => $t->key, 'title' => $t->title, 'description' => $t->description, 'version' => $v->version, 'body' => $v->body,
                    'reviewed' => $v->isReviewed(), 'reviewedBy' => $v->reviewer?->name, 'reviewedOn' => $v->reviewed_at?->toFormattedDateString(), 'reviewNote' => $v->review_note,
                    'versions' => $t->versions()->count()];
            }),
            'placeholders' => LegalDefaults::PLACEHOLDERS,
            'rounds' => FundingRound::with('venture:id,name,slug')->latest('closed_at')->limit(50)->get()->map(fn (FundingRound $r): array => [
                'id' => $r->id, 'venture' => $r->venture->name, 'slug' => $r->venture->slug, 'status' => $r->status, 'raised' => $r->total_raised,
                'price' => (float) $r->price_per_share, 'capTable' => $r->cap_table, 'closedOn' => $r->closed_at->toFormattedDateString(), 'note' => $r->verification_note,
            ]),
            'awaitingFee' => Venture::whereIn('id', Pitch::where('status', 'awaiting_fee')->select('venture_id'))->get(['id', 'name', 'slug'])
                ->map(fn (Venture $v): array => ['id' => $v->id, 'name' => $v->name, 'slug' => $v->slug]),
        ]);
    }

    /** Decision 1: turning commitments on records who gave the legal sign-off. Administrators only. */
    public function updateSettings(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'commitments_enabled' => ['required', 'boolean'],
            'legal_signoff_by' => ['required_if:commitments_enabled,true', 'nullable', 'string', 'max:160'],
            'legal_signoff_on' => ['required_if:commitments_enabled,true', 'nullable', 'date', 'before_or_equal:today'],
            'minimum' => ['required', 'integer', 'min:100', 'max:10000000'],
            'success_fee_percent' => ['sometimes', 'numeric', 'min:0', 'max:20'],
            'syndicate_max_carry' => ['sometimes', 'numeric', 'min:0', 'max:30'],
            'syndicate_minimum' => ['sometimes', 'integer', 'min:500', 'max:10000000'],
        ], ['legal_signoff_by.required_if' => 'Name the lawyer or firm that confirmed commitments are within the Companies Act rules.']);
        $before = DealSettings::all();
        // S18.2 In production investing is switched on only once an escrow partner is active and every active partner is checked.
        if ($data['commitments_enabled'] && ! $before['commitments_enabled'] && config('launch.partner_checks')) {
            $open = array_keys(array_filter(LaunchStages::partnerChecks(), fn (bool $ok): bool => ! $ok));
            if ($open !== []) {
                return back()->withErrors(['commitments_enabled' => 'Not yet: '.implode('; ', $open).'. See Admin → Launch.']);
            }
        }
        $data += ['success_fee_percent' => $before['success_fee_percent'], 'syndicate_max_carry' => $before['syndicate_max_carry'], 'syndicate_minimum' => $before['syndicate_minimum']];
        SiteSettings::set('deals', $data);
        app(RecordAuditEvent::class)->handle('deals.settings_updated', null, $before, $data);

        return back()->with('status', 'deal-settings-saved');
    }

    /** Every edit makes a new version; documents already made keep theirs. */
    public function updateTemplate(Request $request, LegalTemplate $template): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['body' => ['required', 'string', 'min:50', 'max:50000']]);
        $current = $template->current();
        if ($data['body'] !== $current->body) {
            LegalTemplateVersion::create(['legal_template_id' => $template->id, 'version' => $current->version + 1, 'body' => $data['body'], 'created_by' => $this->user($request)->id]);
            app(RecordAuditEvent::class)->handle('legal.template_updated', $template, ['version' => $current->version], ['version' => $current->version + 1]);
        }

        return back()->with('status', 'template-saved');
    }

    /** Records that a lawyer reviewed the current version; the "review before use" notice then goes. */
    public function review(Request $request, LegalTemplate $template): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['note' => ['required', 'string', 'max:255']], [], ['note' => 'who reviewed it']);
        $current = $template->current();
        $current->update(['reviewed_by' => $this->user($request)->id, 'reviewed_at' => now(), 'review_note' => $data['note']]);
        app(RecordAuditEvent::class)->handle('legal.template_reviewed', $template, [], ['version' => $current->version, 'note' => $data['note']]);

        return back()->with('status', 'template-reviewed');
    }

    /** ★ Staff check a closed round; a verified round counts on portfolios and in impact figures. */
    public function verify(Request $request, FundingRound $round): RedirectResponse
    {
        Gate::authorize('staff');
        abort_unless($round->status === 'closed', 403);
        $data = $request->validate(['decision' => ['required', Rule::in(['verify', 'query'])], 'note' => ['required_if:decision,query', 'nullable', 'string', 'max:500']]);
        $verified = $data['decision'] === 'verify';
        $round->update(['status' => $verified ? 'verified' : 'queried', 'verified_by' => $verified ? $this->user($request)->id : null,
            'verified_at' => $verified ? now() : null, 'verification_note' => $data['note'] ?? null]);
        app(RecordAuditEvent::class)->handle('round.'.($verified ? 'verified' : 'queried'), $round);
        if ($verified) {
            // S12.2 Money in escrow for this round is released to the venture only now.
            app(Escrow::class)->roundVerified($round);
            Syndicates::roundVerified($round);
        }
        foreach (ReviewNotifications::founders($round->venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Funding, $verified ? 'Your round is verified' : 'We have a question about your round close',
                $data['note'] ?? 'It now shows on your mentor\'s and investors\' portfolios.', '/ventures/'.$round->venture->slug.'/investors', 'Open', urgent: ! $verified);
        }

        return back();
    }

    public function waive(Venture $venture): RedirectResponse
    {
        Gate::authorize('admin');
        ListingFee::waive($venture);

        return back()->with('status', 'fee-waived');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
