<?php

namespace App\Modules\Platform\Ai\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Ai\AiPrompt;
use App\Modules\Platform\Ai\AiPrompts;
use App\Modules\Platform\Ai\DashboardCopilot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** S9.2 Dashboard briefings, keeping or discarding one's own AI drafts, and staff review of prompts and outputs. */
class AiController extends Controller
{
    public function briefing(Request $request, string $context): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(in_array($context, DashboardCopilot::CONTEXTS, true) && DashboardCopilot::allowed($user, $context), 403);
        try {
            DashboardCopilot::draft($user, $context);
        } catch (RuntimeException $e) {
            return back()->withErrors(['briefing' => $e->getMessage()]);
        }

        return back()->with('status', 'briefing-ready');
    }

    /** ★ The person keeps the draft, with their own edits, or discards it. Only their own drafts. */
    public function decide(Request $request, AiInteraction $interaction, AiAssistant $ai): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($interaction->user_id === $user->id && $interaction->status === AiInteraction::DRAFT, 404);
        $data = $request->validate(['action' => ['required', Rule::in(['keep', 'discard'])], 'text' => ['required_if:action,keep', 'nullable', 'string', 'max:20000']]);
        if ($data['action'] === 'discard') {
            $ai->discard($interaction, $user);
        } else {
            $text = trim((string) $data['text']);
            $ai->approve($interaction, $user, $text !== trim($interaction->output) ? $text : null);
        }

        return back()->with('status', 'ai-'.$data['action']);
    }

    public function admin(Request $request): Response
    {
        Gate::authorize('staff');
        $purpose = (string) $request->query('purpose', '');
        $since = now()->subDays(90);
        $stats = AiInteraction::where('created_at', '>=', $since)->get(['purpose', 'status', 'output', 'final_output'])
            ->groupBy(fn (AiInteraction $i): string => str_starts_with($i->purpose, 'copilot.') ? 'copilot' : $i->purpose)
            ->map(fn ($group, string $key): array => [
                'purpose' => $key, 'drafts' => $group->count(),
                'kept' => $group->where('status', AiInteraction::APPROVED)->count(),
                'edited' => $group->where('status', AiInteraction::APPROVED)->filter(fn (AiInteraction $i): bool => $i->final_output !== null && $i->final_output !== $i->output)->count(),
                'discarded' => $group->where('status', AiInteraction::DISCARDED)->count(),
            ])->sortKeys()->values();

        return Inertia::render('admin/ai', [
            'prompts' => collect(AiPrompts::registry())->map(function (array $p, string $key): array {
                $current = AiPrompts::current($key);

                return ['key' => $key, 'label' => $p['label'], 'body' => $current->body ?? $p['default'], 'version' => $current->version ?? 0,
                    'reviewed' => $current?->reviewed_at !== null, 'reviewedOn' => $current?->reviewed_at?->format('j M Y'), 'isDefault' => $current === null];
            })->values(),
            'stats' => $stats,
            'recent' => AiInteraction::with('user:id,name')->when($purpose !== '', fn ($q) => $q->where('purpose', 'like', $purpose.'%'))->latest('id')->limit(30)->get()
                ->map(fn (AiInteraction $i): array => [
                    'id' => $i->id, 'purpose' => $i->purpose, 'user' => $i->user->name ?? '–', 'status' => $i->status, 'at' => $i->created_at?->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'),
                    'input' => Str::limit($i->input, 600), 'output' => Str::limit($i->output, 1200),
                    'final' => $i->final_output === null ? null : Str::limit($i->final_output, 1200), 'driver' => $i->driver.' / '.$i->model,
                ])->values(),
            'purpose' => $purpose,
            'driver' => (string) config('integrations.ai.driver'),
        ]);
    }

    /** A new version of an instruction; the old versions stay for the record. */
    public function savePrompt(Request $request, string $key): RedirectResponse
    {
        Gate::authorize('admin');
        abort_unless(array_key_exists($key, AiPrompts::registry()), 404);
        $data = $request->validate(['body' => ['required', 'string', 'min:40', 'max:8000']]);
        $user = $this->user($request);
        $version = (int) AiPrompt::where('key', $key)->max('version') + 1;
        AiPrompt::create(['key' => $key, 'version' => $version, 'body' => trim($data['body']), 'created_by' => $user->id]);
        app(RecordAuditEvent::class)->handle('ai.prompt_saved', null, [], ['key' => $key, 'version' => $version]);

        return back()->with('status', 'prompt-saved');
    }

    public function reviewPrompt(Request $request, string $key): RedirectResponse
    {
        Gate::authorize('admin');
        abort_unless(array_key_exists($key, AiPrompts::registry()), 404);
        $user = $this->user($request);
        $current = AiPrompts::current($key)
            ?? AiPrompt::create(['key' => $key, 'version' => 1, 'body' => AiPrompts::registry()[$key]['default'], 'created_by' => $user->id]);
        $current->update(['reviewed_by' => $user->id, 'reviewed_at' => now()]);
        app(RecordAuditEvent::class)->handle('ai.prompt_reviewed', null, [], ['key' => $key, 'version' => $current->version]);

        return back()->with('status', 'prompt-reviewed');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
