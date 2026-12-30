<?php

namespace App\Modules\Ventures\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\VentureReferral;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S60 HQ's referral desk: ventures ask for help; HQ refers each to a partner and records how it went. */
class ReferralAdminController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/venture-referrals', [
            'referrals' => VentureReferral::with('venture:id,name,slug')->orderByRaw("case status when 'requested' then 0 when 'referred' then 1 else 2 end")->latest()->limit(100)->get()
                ->map(fn (VentureReferral $r): array => [
                    'id' => $r->id, 'venture' => $r->venture->name, 'slug' => $r->venture->slug, 'kind' => VentureReferral::KINDS[$r->kind] ?? $r->kind, 'need' => $r->need,
                    'status' => $r->status, 'statusLabel' => VentureReferral::STATUSES[$r->status] ?? $r->status, 'partner' => $r->partner_name, 'contact' => $r->partner_contact,
                    'hqNote' => $r->hq_note, 'outcome' => $r->outcome, 'asked' => $r->created_at->format('j M Y'),
                ]),
        ]);
    }

    public function act(Request $request, VentureReferral $referral): RedirectResponse
    {
        Gate::authorize('staff');
        /** @var User $staff */
        $staff = $request->user();
        $data = $request->validate([
            'action' => ['required', Rule::in(['refer', 'close'])],
            'partner_name' => ['required_if:action,refer', 'nullable', 'string', 'max:160'], 'partner_contact' => ['nullable', 'string', 'max:160'],
            'hq_note' => ['nullable', 'string', 'max:500'],
        ], ['partner_name.required_if' => 'Name the partner you are referring them to.']);
        if ($data['action'] === 'refer') {
            abort_unless(in_array($referral->status, ['requested', 'closed'], true), 409);
            $referral->update(['status' => 'referred', 'partner_name' => $data['partner_name'], 'partner_contact' => $data['partner_contact'] ?? null,
                'hq_note' => $data['hq_note'] ?? null, 'handled_by' => $staff->id, 'referred_at' => now(), 'closed_at' => null]);
            if ($referral->venture->creator !== null) {
                app(Notifier::class)->send($referral->venture->creator, Category::Ventures, 'HQ referred '.$referral->venture->name.' to '.$data['partner_name'],
                    ($data['hq_note'] ?? 'Contact them with the details on your Grow tab.').' Tell us afterwards if it helped.', '/ventures/'.$referral->venture->slug.'/grow#referrals', 'Open Grow', urgent: true);
            }
        } else {
            $referral->update(['status' => 'closed', 'hq_note' => $data['hq_note'] ?? $referral->hq_note, 'handled_by' => $staff->id, 'closed_at' => now()]);
        }
        app(RecordAuditEvent::class)->handle('venture.referral_'.$data['action'], $referral, [], []);

        return back()->with('status', $data['action'] === 'refer' ? 'Referred. The founder was told who to contact.' : 'Referral closed.');
    }
}
