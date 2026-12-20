<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Raise a dispute or a POPIA request, and follow its progress. */
class SupportController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('support/index', [
            // QA E2E-51 People see their own safety reports too (status and outcome only).
            'cases' => SafeguardingCase::where('reporter_id', $user->id)->whereIn('kind', ['dispute', 'popia', 'safeguarding'])->latest('id')->get()
                ->map(fn (SafeguardingCase $c): array => [
                    'id' => $c->id, 'kind' => SafeguardingCase::KINDS[$c->kind], 'reason' => $c->reasonLabel(), 'subject' => $c->subject,
                    'status' => $c->status, 'resolution' => $c->resolution, 'created' => $c->created_at->format('j M Y'),
                    'due' => $c->due_at?->format('j M Y'), 'download' => $c->export_path !== null,
                ]),
            'disputeReasons' => SafeguardingCase::DISPUTE_REASONS,
            'popiaReasons' => SafeguardingCase::POPIA_REASONS,
            'safeguardingReasons' => SafeguardingCase::SAFEGUARDING_REASONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['dispute', 'popia', 'safeguarding'])],
            'reason' => ['required', Rule::in(array_keys(match ($request->input('kind')) {
                'popia' => SafeguardingCase::POPIA_REASONS, 'safeguarding' => SafeguardingCase::SAFEGUARDING_REASONS, default => SafeguardingCase::DISPUTE_REASONS,
            }))],
            'subject' => ['required_if:kind,dispute', 'nullable', 'string', 'max:160'],
            // A correction request says what is wrong and what it should be (S7-A2).
            'details' => [Rule::requiredIf(fn (): bool => $request->input('kind') === 'dispute' || $request->input('reason') === 'correction'), 'nullable', 'string', 'max:3000'],
            'other_party_email' => ['nullable', 'email', Rule::exists('users', 'email')],
        ], ['other_party_email.exists' => 'We could not find anyone with that email. Leave it empty and describe them instead.']);

        if ($data['kind'] === 'popia' && SafeguardingCase::where('reporter_id', $user->id)->where('kind', 'popia')->where('reason', $data['reason'])->whereIn('status', SafeguardingCase::ACTIVE)->exists()) {
            return back()->withErrors(['reason' => 'You already have this request open. We will reply within 30 days.']);
        }

        $case = SafeguardingCase::create([
            'kind' => $data['kind'], 'source' => 'person', 'reporter_id' => $user->id, 'reason' => $data['reason'],
            'subject' => $data['subject'] ?? SafeguardingCase::POPIA_REASONS[$data['reason']] ?? SafeguardingCase::SAFEGUARDING_REASONS[$data['reason']] ?? null, 'details' => $data['details'] ?? null,
            'other_party_id' => isset($data['other_party_email']) ? User::where('email', $data['other_party_email'])->value('id') : null,
            'involves_minor' => $data['kind'] === 'safeguarding' && $user->date_of_birth !== null && $user->date_of_birth->age < 18,
        ]);
        app(RecordAuditEvent::class)->handle('case.opened', $case, [], ['kind' => $case->kind]);
        foreach (User::role(['moderator', 'admin'])->get() as $staff) {
            app(Notifier::class)->send($staff, Category::Account, 'New '.strtolower(SafeguardingCase::KINDS[$case->kind]).' #'.$case->id, $case->reasonLabel(), '/admin/cases/'.$case->id, 'Open case');
        }

        return back()->with('status', 'case-opened');
    }

    public function download(Request $request, SafeguardingCase $case): StreamedResponse
    {
        abort_unless($case->reporter_id === $this->user($request)->id && $case->export_path !== null, 404);
        app(RecordAuditEvent::class)->handle('popia.export_downloaded', $case);

        return Storage::disk('local')->download($case->export_path, 'my-grassroots-data.json');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
