<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Models\SafeguardingCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Safeguarding queue: cases involving under-18s first, then oldest; 24-hour target. */
class SafeguardingController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');
        $cases = SafeguardingCase::with(['reporter:id,name', 'message.user:id,name'])->where('status', 'open')
            ->orderByDesc('involves_minor')->oldest()->get();

        return Inertia::render('admin/safeguarding/index', [
            'cases' => $cases->map(fn (SafeguardingCase $c): array => [
                'id' => $c->id, 'source' => $c->source, 'reason' => $c->reason, 'details' => $c->details,
                'involvesMinor' => $c->involves_minor, 'reporter' => $c->reporter?->name,
                'author' => $c->message?->user->name, 'message' => $c->message?->body, 'conversationId' => $c->conversation_id,
                'waiting' => $c->created_at->diffForHumans(), 'overdue' => $c->created_at->lt(now()->subHours(SafeguardingCase::TARGET_HOURS)),
            ]),
        ]);
    }

    public function resolve(Request $request, SafeguardingCase $case): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['outcome' => ['required', Rule::in(['resolved', 'dismissed', 'escalated'])], 'resolution' => ['required', 'string', 'max:2000']]);
        /** @var User $staff */
        $staff = $request->user();
        $case->update(['status' => $data['outcome'], 'resolution' => $data['resolution'], 'handled_by' => $staff->id, 'resolved_at' => now()]);
        app(RecordAuditEvent::class)->handle('safeguarding.'.$data['outcome'], $case);

        return back();
    }
}
