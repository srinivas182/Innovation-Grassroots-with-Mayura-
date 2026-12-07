<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\ReviewItem;
use App\Modules\Ventures\Models\ReviewMessage;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;
use App\Modules\Ventures\Support\ListingView;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** FO-07 review status for founders, submitting for due diligence, questions to the reviewer, and FO-08 the live listing preview. */
class ReviewController extends Controller
{
    public function status(Venture $venture): Response
    {
        Gate::authorize('update', $venture);
        $pitch = Pitch::firstOrCreate(['venture_id' => $venture->id]);
        $review = $venture->reviews()->with(['items', 'messages.user:id,name'])->first();
        $decided = $review !== null && ! $review->isActive();

        return Inertia::render('ventures/review', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name, 'status' => $venture->status->value],
            'pitchStatus' => $pitch->status,
            'canSubmit' => $this->blocker($venture, $pitch) === null,
            'blocker' => $this->blocker($venture, $pitch),
            'approval' => ['approved' => $pitch->mentor_approved_at?->toFormattedDateString(), 'requested' => $pitch->approval_requested_at?->toFormattedDateString(),
                'hasMentor' => ReviewNotifications::mentorship($venture) !== null, 'note' => $pitch->mentor_note],
            'targetDays' => (int) config('ventures.review.target_days'),
            'review' => $review === null ? null : [
                'id' => $review->id, 'round' => $review->round, 'status' => $review->status,
                'submitted' => $review->submitted_at->toFormattedDateString(), 'due' => $review->due_at->toFormattedDateString(),
                'decided' => $review->decided_at?->toFormattedDateString(), 'note' => $review->decision_note,
                'grade' => $decided ? $review->risk_grade : null,
                // Item feedback is shown once a decision is made, so founders see a complete, checked picture.
                'items' => $decided ? $review->items->map(fn (ReviewItem $i): array => [
                    'area' => config('ventures.review.checklist.'.$i->area.'.label', $i->area), 'label' => $i->label, 'status' => $i->status, 'note' => $i->note,
                ])->values() : [],
                'messages' => $review->messages->map(fn (ReviewMessage $m): array => [
                    'id' => $m->id, 'body' => $m->body, 'fromStaff' => $m->from_staff, 'by' => $m->from_staff ? 'Review team' : $m->user?->name, 'at' => $m->created_at->diffForHumans(),
                ]),
            ],
            'history' => $venture->reviews()->offset(1)->limit(20)->get()->map(fn (VentureReview $r): array => ['round' => $r->round, 'status' => $r->status, 'decided' => $r->decided_at?->toFormattedDateString()]),
        ]);
    }

    public function submit(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $pitch = Pitch::firstOrCreate(['venture_id' => $venture->id]);
        if (($blocker = $this->blocker($venture, $pitch)) !== null) {
            return back()->withErrors(['submit' => $blocker]);
        }
        /** @var User $user */
        $user = $request->user();

        $review = DB::transaction(function () use ($venture, $pitch, $user): VentureReview {
            $review = VentureReview::create([
                'venture_id' => $venture->id, 'pitch_id' => $pitch->id, 'round' => $venture->reviews()->count() + 1, 'submitted_by' => $user->id,
                'submitted_at' => now(), 'due_at' => now()->addDays((int) config('ventures.review.target_days', 7)),
            ]);
            foreach ((array) config('ventures.review.checklist') as $area => $group) {
                foreach ($group['items'] as $key => $label) {
                    $review->items()->create(['area' => $area, 'item_key' => $area.'.'.$key, 'label' => $label]);
                }
            }
            $venture->update(['status' => VentureStatus::InReview, 'submitted_at' => $venture->submitted_at ?? now()]);
            $pitch->update(['status' => 'submitted']);

            return $review;
        });
        app(RecordAuditEvent::class)->handle('review.submitted', $review, [], ['venture' => $venture->id, 'round' => $review->round]);
        foreach (User::role(['moderator', 'admin'])->get() as $staff) {
            app(Notifier::class)->send($staff, Category::Ventures, 'New pitch to review: '.$venture->name, 'Round '.$review->round.'.', '/admin/reviews/'.$review->id, 'Open');
        }

        return back()->with('status', 'review-submitted');
    }

    public function message(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $review = $venture->reviews()->first();
        abort_if($review === null, 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        /** @var User $user */
        $user = $request->user();
        $review->messages()->create(['user_id' => $user->id, 'from_staff' => false, 'body' => $data['body']]);

        $staff = $review->assignee !== null ? collect([$review->assignee]) : User::role(['moderator', 'admin'])->get();
        foreach ($staff as $member) {
            app(Notifier::class)->send($member, Category::Ventures, 'Question from '.$venture->name, $data['body'], '/admin/reviews/'.$review->id, 'Reply');
        }

        return back();
    }

    public function preview(Venture $venture): Response
    {
        Gate::authorize('update', $venture);

        return Inertia::render('ventures/listing', ['listing' => ListingView::for($venture), 'preview' => true, 'slug' => $venture->slug]);
    }

    /** Why the pitch cannot be submitted right now, or null when it can. */
    private function blocker(Venture $venture, Pitch $pitch): ?string
    {
        $latest = $venture->reviews()->first();
        if ($latest !== null) {
            if ($latest->isActive()) {
                return 'Your pitch is already being reviewed.';
            }
            if ($latest->status === 'approved') {
                return 'Your pitch is approved and listed.';
            }
            $retryFrom = ($latest->decided_at ?? now())->copy()->addDays(90);
            if ($latest->status === 'rejected' && $retryFrom->isFuture()) {
                return 'This pitch was not accepted. You can submit again after '.$retryFrom->toFormattedDateString().'.';
            }
        }

        if (! in_array($pitch->status, ['ready', 'returned'], true)) {
            return 'Finish your pitch and mark it ready first.';
        }

        return $pitch->mentor_approved_at === null ? 'Your mentor must approve the pitch before you submit it.' : null;
    }
}
