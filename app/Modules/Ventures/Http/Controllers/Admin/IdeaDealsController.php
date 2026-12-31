<?php

namespace App\Modules\Ventures\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Partners\PartnerReport;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\IdeaBank\IdeaMarket;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaFee;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaUnlock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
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
            // S55 marketplace: fees and what HQ covers, prototypes waiting for a check, fees collected.
            'market' => array_map(fn ($v) => is_bool($v) ? $v : (int) $v, IdeaMarket::settings()),
            'prototypes' => Idea::with('owner:id,name')->where('readiness', 'prototype')->whereNotNull('proof_document_id')->whereNull('proof_verified_at')
                ->whereIn('status', ['awaiting_fee', 'listed'])->latest('registered_at')->limit(30)->get()->map(fn (Idea $i): array => [
                    'id' => $i->id, 'slug' => $i->slug, 'title' => $i->title, 'seller' => $i->owner->name, 'proof' => URL::temporarySignedRoute('ventures.documents.download', now()->addMinutes(30), ['document' => $i->proof_document_id]),
                ])->values(),
            'fees' => IdeaFee::with(['idea:id,title', 'user:id,name'])->latest('id')->limit(30)->get()->map(fn (IdeaFee $f): array => [
                'id' => $f->id, 'fee' => IdeaMarket::FEES[$f->fee] ?? $f->fee, 'who' => $f->user->name, 'idea' => $f->idea?->title, 'amount' => intdiv($f->amount_cents, 100),
                'status' => $f->status, 'reason' => $f->covered_reason, 'on' => $f->created_at->format('j M Y'),
            ])->values(),
            'listed' => Idea::where('status', 'listed')->where('deal', '!=', 'team')->orderByDesc('featured_until')->latest('registered_at')->limit(40)->get(['id', 'title', 'sector', 'featured_until'])
                ->map(fn (Idea $i): array => ['id' => $i->id, 'title' => $i->title, 'featuredUntil' => $i->isFeatured() ? $i->featured_until?->format('j M Y') : null])->values(),
        ]);
    }

    /** S55 Fees on or off, the amounts, and when Grassroots Enterprise covers the listing fee. */
    public function market(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'fees_on' => ['required', 'boolean'], 'featured_max' => ['required', 'integer', 'between:1,10'],
            'listing_idea' => ['required', 'integer', 'between:0,1000000'], 'listing_prototype' => ['required', 'integer', 'between:0,1000000'],
            'unlock' => ['required', 'integer', 'between:0,1000000'], 'featured_7' => ['required', 'integer', 'between:0,1000000'], 'featured_30' => ['required', 'integer', 'between:0,1000000'],
            'cover_first_listing' => ['required', 'boolean'], 'cover_youth' => ['required', 'boolean'], 'cover_certified' => ['required', 'boolean'],
        ]);
        SiteSettings::set('idea_market', $data);
        app(RecordAuditEvent::class)->handle('idea_bank.market_settings', $request->user(), [], $data);

        return back()->with('status', 'Idea Bank fees saved.');
    }

    /** S55 HQ checked a prototype's proof (or not), or features an idea for free. */
    public function idea(Request $request, Idea $idea): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['action' => ['required', Rule::in(['verify', 'reject', 'feature', 'unfeature'])], 'note' => ['nullable', 'string', 'max:300']]);
        match ($data['action']) {
            'verify' => $idea->forceFill(['proof_verified_at' => now(), 'proof_verified_by' => $request->user()?->id])->save(),
            'reject' => $idea->forceFill(['proof_verified_at' => null, 'proof_verified_by' => null])->save(),
            'feature' => $idea->forceFill(['featured_until' => now()->addDays(30)])->save(),
            default => $idea->forceFill(['featured_until' => null])->save(),
        };
        if (in_array($data['action'], ['verify', 'reject'], true)) {
            app(Notifier::class)->send($idea->owner, Category::Ventures, $data['action'] === 'verify' ? 'Your prototype was checked' : 'Your prototype proof needs another look',
                $data['action'] === 'verify' ? 'Buyers now see "Prototype checked by HQ" on "'.$idea->title.'".' : ($data['note'] ?? 'HQ could not confirm it from the file. Upload a clearer photo, video or report.'),
                '/ideas/'.$idea->slug, 'Open');
        }
        app(RecordAuditEvent::class)->handle('idea.'.$data['action'], $idea, [], ['note' => $data['note'] ?? null]);

        return back()->with('status', match ($data['action']) {
            'verify' => 'Prototype checked. The seller was told.', 'reject' => 'Sent back to the seller.', 'feature' => 'Featured for 30 days, free.', default => 'No longer featured.',
        });
    }

    /**
     * S59 Minutes of 30 Dec, points 4-6: HQ checks the buyer's proof of payment, uploads its own receipt and marks the
     * transaction completed (the invoice and certificate are issued). Then HQ pays the seller and uploads the payout
     * slip, which the seller can see.
     */
    public function act(Request $request, IdeaOffer $offer, DocumentStorage $storage): RedirectResponse
    {
        Gate::authorize('staff');
        /** @var User $staff */
        $staff = $request->user();
        $data = $request->validate([
            'action' => ['required', Rule::in(['received', 'released'])], 'note' => ['required', 'string', 'max:300'],
            'receipt' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
        ], [
            'note.required' => 'Write the escrow partner\'s reference or what you checked.',
            'receipt.required' => 'Upload the receipt or slip first (PDF or photo).', 'receipt.mimes' => 'Upload a PDF, PNG or JPG.', 'receipt.max' => 'The file can be up to 10 MB.',
        ]);
        /** @var UploadedFile $file */
        $file = $data['receipt'];
        // S64 Mohit 31 Dec, point 5: a page that still shows an earlier step gets a clear message, not a "409 Conflict" page.
        $ready = $data['action'] === 'received'
            ? $offer->status === 'concluded'
            : $offer->status === 'transferred' && $offer->released_at === null && $offer->amount > 0;
        if (! $ready) {
            return back()->withErrors(['receipt' => $offer->released_at !== null
                ? 'The seller was already marked paid. Refresh the page to see it under Completed idea sales.'
                : 'This deal has moved to its next step. Refresh the page and try again.']);
        }
        if ($data['action'] === 'received') {
            $offer->forceFill(['hq_receipt_document_id' => $storage->store($file, $offer, $staff)->id])->save();
            IdeaBank::transfer($offer, $data['note']);
        } else {
            $offer->update(['released_at' => now(), 'escrow_note' => $data['note'], 'payout_proof_document_id' => $storage->store($file, $offer, $staff)->id]);
            app(Notifier::class)->send($offer->idea->owner, Category::Ventures, 'You have been paid for "'.$offer->idea->title.'"',
                'R'.number_format($offer->amount, 0, '.', ' ').' was released from escrow to you. The payment slip is on the deal page.', '/idea-offers/'.$offer->id, 'See the slip');
        }
        app(RecordAuditEvent::class)->handle('idea.escrow_'.$data['action'], $offer, [], ['note' => $data['note']]);
        PartnerReport::close('idea_offer', $offer->id, $data['action'], $staff);

        return back()->with('status', $data['action'] === 'received'
            ? 'Transaction completed. The invoice and completion certificate were issued; the buyer and the seller can see them.'
            : 'Seller payout recorded with the slip. The seller was told.');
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
