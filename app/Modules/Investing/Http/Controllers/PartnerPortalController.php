<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Escrow\EscrowRelease;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\PartnerReport;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\IdeaOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S22.3 The partner portal: a licensed partner's own staff see the payments it holds and what is due, and manual partners
 * report money received, released or refunded. Staff still verify every report before anything changes.
 */
class PartnerPortalController extends Controller
{
    public function index(Request $request): Response
    {
        $partner = $this->partner($request);
        $payments = EscrowPayment::with(['commitment.venture:id,name', 'commitment.user:id,name', 'releases'])->where('partner_id', $partner->id)
            ->whereNotIn('status', ['cancelled'])->latest('id')->limit(300)->get();
        $reports = PartnerReport::where('investment_partner_id', $partner->id)->where('status', 'open')->get()->groupBy(fn (PartnerReport $r): string => $r->subject_type.':'.$r->subject_id);
        $isEscrow = Partners::active('escrow')?->id === $partner->id;
        $ideas = $isEscrow ? IdeaOffer::with(['idea:id,title', 'buyer:id,name'])->whereIn('status', ['concluded', 'transferred'])->whereNull('released_at')->latest('id')->get() : collect();

        return Inertia::render('partner/portal', [
            'partner' => ['name' => $partner->name, 'manual' => $partner->driver === 'manual', 'roles' => $partner->roles,
                'contractExpiresOn' => $partner->contract_expires_on?->toFormattedDateString()],
            'others' => $this->user($request)->can('staff') ? [] : $this->partners($request)->where('id', '!=', $partner->id)->map(fn (InvestmentPartner $p): array => ['id' => $p->id, 'name' => $p->name])->values(),
            'totals' => collect(EscrowPayment::HELD)->mapWithKeys(fn (string $s): array => [$s => (int) $payments->where('status', $s)->sum('amount')])->all(),
            'statuses' => EscrowPayment::STATUSES,
            'payments' => $payments->map(fn (EscrowPayment $p): array => [
                'id' => $p->id, 'reference' => $p->reference, 'amount' => $p->amount, 'fee' => $p->fee, 'status' => $p->status,
                'investor' => $p->commitment->user->name, 'venture' => $p->commitment->venture->name, 'created' => $p->created_at->toFormattedDateString(),
                'due' => $p->releases->where('status', 'due')->map(fn (EscrowRelease $r): array => ['kind' => $r->kind, 'amount' => $r->amount])->values(),
                'mismatch' => $p->mismatch,
                'reported' => isset($reports['escrow_payment:'.$p->id]) ? $reports['escrow_payment:'.$p->id]->map(fn (PartnerReport $r): string => PartnerReport::KINDS[$r->kind])->values() : [],
            ]),
            'ideas' => $ideas->map(fn (IdeaOffer $o): array => [
                'id' => $o->id, 'reference' => $o->escrow_reference, 'title' => $o->idea->title, 'buyer' => $o->buyer->name,
                'amount' => $o->amount + (int) $o->commission_amount, 'payout' => $o->amount,
                'status' => $o->status === 'concluded' ? 'Waiting for the buyer\'s payment' : 'Payout to the innovator due',
                'reported' => isset($reports['idea_offer:'.$o->id]) ? $reports['idea_offer:'.$o->id]->map(fn (PartnerReport $r): string => PartnerReport::KINDS[$r->kind])->values() : [],
            ])->values(),
            'kinds' => PartnerReport::KINDS,
        ]);
    }

    public function report(Request $request): RedirectResponse
    {
        $partner = $this->partner($request);
        abort_unless($partner->driver === 'manual', 403, 'This partner reports through its API.');
        $data = $request->validate([
            'subject_type' => ['required', Rule::in(['escrow_payment', 'idea_offer'])], 'subject_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in(array_keys(PartnerReport::KINDS))], 'reference' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['reference.required' => 'Give your own transaction reference so our team can match it.']);
        if ($data['subject_type'] === 'escrow_payment') {
            $payment = EscrowPayment::where('partner_id', $partner->id)->findOrFail($data['subject_id']);
            $label = $payment->reference;
        } else {
            abort_unless(Partners::active('escrow')?->id === $partner->id, 403);
            $label = (string) IdeaOffer::findOrFail($data['subject_id'])->escrow_reference;
        }
        $report = PartnerReport::create($data + ['investment_partner_id' => $partner->id, 'user_id' => $this->user($request)->id, 'status' => 'open']);
        app(RecordAuditEvent::class)->handle('partner.reported', $report, [], ['kind' => $data['kind'], 'subject' => $label]);
        foreach (User::role('admin')->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Funding, $partner->name.': '.PartnerReport::KINDS[$data['kind']].' for '.$label,
                'Reference '.$data['reference'].'. Check it in the partner\'s portal, then record it.', $data['subject_type'] === 'escrow_payment' ? '/admin/escrow' : '/admin/idea-deals', 'Verify', urgent: true);
        }

        return back()->with('status', 'Reported. Our team verifies it and updates the payment.');
    }

    /** @return Collection<int, InvestmentPartner> */
    private function partners(Request $request): Collection
    {
        return InvestmentPartner::whereHas('users', fn ($q) => $q->where('users.id', $this->user($request)->id))->orderBy('name')->get()->toBase();
    }

    private function partner(Request $request): InvestmentPartner
    {
        $partners = $this->partners($request);
        $chosen = $request->integer('p');
        $partner = $chosen > 0 ? $partners->firstWhere('id', $chosen) : $partners->first();
        abort_if($partner === null, 403, 'This portal is for the staff of licensed partners.');

        return $partner;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
