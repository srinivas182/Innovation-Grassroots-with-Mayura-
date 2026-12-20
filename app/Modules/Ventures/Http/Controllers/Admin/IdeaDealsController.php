<?php

namespace App\Modules\Ventures\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Partners\PartnerReport;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaUnlock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S19.4 Staff record idea payments arriving in escrow and the payout; admins set the commission and guidance prices. */
class IdeaDealsController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');
        $reports = PartnerReport::openFor('idea_offer');

        return Inertia::render('admin/idea-deals', [
            'deals' => IdeaOffer::with(['idea:id,title,slug,owner_id', 'buyer:id,name', 'idea.owner:id,name'])->whereIn('status', ['concluded', 'transferred'])
                ->orderByRaw("status = 'transferred'")->latest('concluded_at')->limit(100)->get()->map(fn (IdeaOffer $o): array => [
                    'id' => $o->id, 'idea' => $o->idea->title, 'innovator' => $o->idea->owner->name, 'buyer' => $o->buyer->name, 'deal' => Idea::DEALS[$o->deal] ?? $o->deal,
                    'amount' => $o->amount, 'commission' => (int) $o->commission_amount, 'reference' => $o->escrow_reference, 'status' => $o->status,
                    'received' => $o->funds_received_at?->format('j M Y'), 'released' => $o->released_at?->format('j M Y'), 'note' => $o->escrow_note,
                    'partnerReport' => $reports[$o->id] ?? null,
                ])->values(),
            // QA E2E-58 Negotiations still open and the NDAs behind them, so staff see a deal before it is signed.
            'negotiations' => IdeaOffer::with(['idea:id,title,owner_id', 'idea.owner:id,name', 'buyer:id,name'])->whereIn('status', ['open', 'accepted'])
                ->latest('updated_at')->limit(50)->get()->map(fn (IdeaOffer $o): array => ['id' => $o->id, 'idea' => $o->idea->title, 'innovator' => $o->idea->owner->name,
                    'buyer' => $o->buyer->name, 'deal' => Idea::DEALS[$o->deal] ?? $o->deal, 'amount' => $o->amount, 'status' => IdeaOffer::STATUSES[$o->status] ?? $o->status,
                    'updated' => $o->updated_at?->format('j M Y')])->values(),
            'ndas' => IdeaUnlock::with(['idea:id,title', 'buyer:id,name'])->latest('id')->limit(50)->get()->map(fn (IdeaUnlock $u): array => ['idea' => $u->idea->title,
                'buyer' => $u->buyer->name, 'signed' => $u->signed_at?->format('j M Y'), 'document' => $u->legal_document_id])->values(),
            'settings' => ['commission_percent' => IdeaBank::commissionPercent(), 'guidance' => collect(Idea::READINESS)->map(fn (string $l, string $k): array => IdeaBank::guidance($k))],
            'levels' => Idea::READINESS,
            'isAdmin' => request()->user()?->can('admin') ?? false,
        ]);
    }

    public function act(Request $request, IdeaOffer $offer): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['action' => ['required', Rule::in(['received', 'released'])], 'note' => ['required', 'string', 'max:300']],
            ['note.required' => 'Write the escrow partner\'s reference or what you checked.']);
        if ($data['action'] === 'received') {
            abort_unless($offer->status === 'concluded', 409);
            IdeaBank::transfer($offer, $data['note']);
        } else {
            abort_unless($offer->status === 'transferred' && $offer->released_at === null && $offer->amount > 0, 409);
            $offer->update(['released_at' => now(), 'escrow_note' => $data['note']]);
            app(Notifier::class)->send($offer->idea->owner, Category::Ventures, 'You have been paid for "'.$offer->idea->title.'"',
                'R'.number_format($offer->amount, 0, '.', ' ').' was released from escrow to you.', '/ideas/'.$offer->idea->slug, 'Open your idea');
        }
        app(RecordAuditEvent::class)->handle('idea.escrow_'.$data['action'], $offer, [], ['note' => $data['note']]);
        PartnerReport::close('idea_offer', $offer->id, $data['action'], $request->user());

        return back();
    }

    public function settings(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'commission_percent' => ['required', 'numeric', 'between:0,30'],
            'guidance' => ['required', 'array'],
            'guidance.*' => ['required', 'array', 'size:2'], 'guidance.*.*' => ['required', 'integer', 'min:0'],
        ]);
        $guidance = array_intersect_key($data['guidance'], Idea::READINESS);
        SiteSettings::set('idea_bank', ['commission_percent' => (float) $data['commission_percent'], 'guidance' => $guidance]);
        app(RecordAuditEvent::class)->handle('idea_bank.settings_updated', $request->user(), [], $data);

        return back();
    }
}
