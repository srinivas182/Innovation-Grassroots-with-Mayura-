<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S7-C2 Staff check the exits founders record; checked exits show on portfolios and the founders become alumni. */
class ExitAdminController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('investing/admin-exits', [
            'exits' => VentureExit::with(['venture:id,name,slug', 'recorder:id,name'])->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->limit(100)->get()
                ->map(fn (VentureExit $e): array => [
                    'id' => $e->id, 'venture' => $e->venture->name, 'slug' => $e->venture->slug, 'kind' => VentureExit::KINDS[$e->kind] ?? $e->kind,
                    'on' => $e->exit_on->toFormattedDateString(), 'value' => $e->value, 'details' => $e->details, 'status' => $e->status,
                    'recordedBy' => $e->recorder->name ?? null, 'note' => $e->check_note,
                ])->values(),
        ]);
    }

    public function decide(Request $request, VentureExit $exit, Notifier $notifier): RedirectResponse
    {
        Gate::authorize('staff');
        abort_unless($exit->status === 'pending', 409);
        $data = $request->validate(['decision' => ['required', 'in:checked,rejected'], 'note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:2000']]);
        /** @var User $staff */
        $staff = $request->user();
        $exit->update(['status' => $data['decision'], 'checked_by' => $staff->id, 'checked_at' => now(), 'check_note' => $data['note'] ?? null]);
        app(RecordAuditEvent::class)->handle('venture.exit_'.$data['decision'], $exit, ['status' => 'pending'], ['status' => $data['decision']]);
        $venture = $exit->venture;

        if ($data['decision'] === 'rejected') {
            foreach (ReviewNotifications::founders($venture) as $founder) {
                $notifier->send($founder, Category::Funding, 'We could not confirm the exit yet', $data['note'] ?? null, '/ventures/'.$venture->slug.'/cap-table', 'See what we need');
            }

            return back()->with('status', 'exit-rejected');
        }

        foreach (Updates::investors($venture) as $investor) {
            $notifier->send($investor, Category::Funding, $venture->name.': exit confirmed', (VentureExit::KINDS[$exit->kind] ?? $exit->kind).' on '.$exit->exit_on->toFormattedDateString().'.',
                '/investor/portfolio/'.$venture->slug, 'Open the investment');
        }
        // ★ Alumni invitation: founders who have exited are the mentors and angels the next founders need.
        foreach (ReviewNotifications::founders($venture) as $founder) {
            $notifier->send($founder, Category::Account, 'Congratulations on the exit. Will you help the next founders?',
                'You can mentor a team (apply below) or invest in new ventures from your investor dashboard at /investor/onboarding.', '/mentor/apply', 'Become a mentor');
        }

        return back()->with('status', 'exit-checked');
    }
}
