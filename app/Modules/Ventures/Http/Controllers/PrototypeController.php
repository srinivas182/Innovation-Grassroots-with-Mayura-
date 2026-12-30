<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S19.1 Founders record prototype steps; staff check them before they show as verified on the passport. */
class PrototypeController extends Controller
{
    public function store(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $data = $request->validate([
            'level' => ['required', 'integer', Rule::in(array_keys(PrototypeEvidence::LEVELS))],
            'users_tested' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'summary' => ['required', 'string', 'min:20', 'max:1000'],
            'media_url' => ['nullable', 'url:https', 'max:500'],
        ], ['summary.min' => 'Say in a sentence or two what you built and what you learnt.']);

        PrototypeEvidence::create([...$data, 'users_tested' => (int) ($data['users_tested'] ?? 0), 'venture_id' => $venture->id, 'created_by' => $request->user()?->id]);

        return back()->with('success', 'Added. It shows as self-reported until our team checks it.');
    }

    public function destroy(Venture $venture, PrototypeEvidence $evidence): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless($evidence->venture_id === $venture->id && $evidence->verified_at === null, 404);
        $evidence->delete();

        return back();
    }

    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/prototypes', [
            'evidence' => PrototypeEvidence::with(['venture:id,name,slug', 'team:id,name,slug'])->latest()->limit(100)->get()
                ->map(fn (PrototypeEvidence $p): array => [...$p->toCard(), 'venture' => $p->ownerName(), 'slug' => $p->venture?->slug])->values(),
        ]);
    }

    public function verify(Request $request, PrototypeEvidence $evidence): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['decision' => ['required', Rule::in(['verify', 'unverify'])], 'note' => ['required', 'string', 'max:500']],
            ['note.required' => 'Say what you checked, for example "Saw it working on a video call, 4 Mar".']);
        $before = $evidence->only(['verified_at', 'verification_note']);
        $evidence->update($data['decision'] === 'verify'
            ? ['verified_at' => now(), 'verified_by' => $request->user()?->id, 'verification_note' => $data['note']]
            : ['verified_at' => null, 'verified_by' => null, 'verification_note' => $data['note']]);
        app(RecordAuditEvent::class)->handle('prototype.'.$data['decision'], $evidence, $before, $evidence->only(['verified_at', 'verification_note']));

        return back();
    }
}
