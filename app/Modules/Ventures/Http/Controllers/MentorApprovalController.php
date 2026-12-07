<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ConflictCheck;
use App\Modules\Ventures\Support\ListingView;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S5-B2 Mentor approval gate. The team's mentor approves the pitch for due diligence after
 * confirming they have no conflict of interest. Without approval the team cannot submit.
 */
class MentorApprovalController extends Controller
{
    public function request(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $mentorship = ReviewNotifications::mentorship($venture);
        if ($mentorship === null) {
            return back()->withErrors(['approval' => 'Your team needs a mentor first. Find one on the Mentors page.']);
        }
        $pitch = Pitch::firstOrCreate(['venture_id' => $venture->id]);
        if (! in_array($pitch->status, ['ready', 'returned'], true)) {
            return back()->withErrors(['approval' => 'Mark your pitch ready first.']);
        }
        $pitch->update(['approval_requested_at' => now()]);
        app(Notifier::class)->send($mentorship->mentor, Category::Ventures, $venture->name.' asks you to approve their pitch',
            'Check it and approve it for due diligence, or tell them what to fix.', '/ventures/'.$venture->slug.'/approval', 'Review pitch', urgent: true);

        return back()->with('status', 'approval-requested');
    }

    public function show(Request $request, Venture $venture): Response
    {
        $mentor = $this->mentor($request, $venture);
        $pitch = Pitch::firstOrCreate(['venture_id' => $venture->id]);

        return Inertia::render('ventures/approval', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name],
            'listing' => ListingView::for($venture),
            'pitchStatus' => $pitch->status,
            'approved' => $pitch->mentor_approved_at?->toFormattedDateString(),
            'note' => $pitch->mentor_note,
            'conflict' => ConflictCheck::declared($mentor, $venture),
        ]);
    }

    public function approve(Request $request, Venture $venture): RedirectResponse
    {
        $mentor = $this->mentor($request, $venture);
        $data = $request->validate([
            'no_conflict' => ['accepted'],
            'note' => ['required', 'string', 'min:40', 'max:2000'],
        ], ['no_conflict.accepted' => 'Confirm you have no conflict of interest.', 'note.min' => 'Write a few sentences investors can read: why you back this team.']);
        if (($conflict = ConflictCheck::declared($mentor, $venture)) !== null) {
            return back()->withErrors(['no_conflict' => 'You declared a conflict ('.$conflict.'). Another mentor or staff member must approve.']);
        }
        $pitch = Pitch::firstOrCreate(['venture_id' => $venture->id]);
        if (! in_array($pitch->status, ['ready', 'returned'], true)) {
            return back()->withErrors(['note' => 'The pitch is not ready for approval.']);
        }
        $pitch->update(['mentor_approved_by' => $mentor->id, 'mentor_approved_at' => now(), 'mentor_note' => $data['note']]);
        app(RecordAuditEvent::class)->handle('pitch.mentor_approved', $pitch, [], ['mentor' => $mentor->id, 'no_conflict_confirmed' => true]);
        foreach (ReviewNotifications::founders($venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Ventures, $mentor->name.' approved your pitch', 'You can now submit it for due diligence.', '/ventures/'.$venture->slug.'/review', 'Submit');
        }

        return back()->with('status', 'approved');
    }

    private function mentor(Request $request, Venture $venture): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(ReviewNotifications::mentorship($venture)?->mentor_id === $user->id, 403, 'Only the team\'s mentor can approve this pitch.');

        return $user;
    }
}
