<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Models\ConflictDeclaration;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Conflict-of-interest declarations, for mentors and staff (anyone may declare). */
class ConflictController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('settings/conflicts', [
            'declarations' => ConflictDeclaration::where('user_id', $user->id)->latest('id')->get()->map(fn (ConflictDeclaration $d): array => [
                'id' => $d->id, 'subjectType' => ConflictDeclaration::SUBJECTS[$d->subject_type] ?? $d->subject_type, 'subject' => $d->subject_label,
                'matched' => $d->subject_id !== null, 'relationship' => ConflictDeclaration::RELATIONSHIPS[$d->relationship] ?? $d->relationship,
                'details' => $d->details, 'declared' => $d->created_at->toFormattedDateString(), 'withdrawn' => $d->withdrawn_at?->toFormattedDateString(),
            ]),
            'subjects' => ConflictDeclaration::SUBJECTS,
            'relationships' => ConflictDeclaration::RELATIONSHIPS,
            'required' => $user->hasAnyRole(['mentor', 'moderator', 'admin']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'subject_type' => ['required', Rule::in(array_keys(ConflictDeclaration::SUBJECTS))],
            'subject_label' => ['required', 'string', 'max:160'],
            'relationship' => ['required', Rule::in(array_keys(ConflictDeclaration::RELATIONSHIPS))],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        $declaration = ConflictDeclaration::create($data + ['user_id' => $user->id, 'subject_id' => $this->match($data['subject_type'], $data['subject_label'])]);
        app(RecordAuditEvent::class)->handle('conflict.declared', $declaration, [], $data);

        return back()->with('status', 'conflict-declared');
    }

    public function withdraw(Request $request, ConflictDeclaration $declaration): RedirectResponse
    {
        abort_unless($declaration->user_id === $this->user($request)->id, 403);
        $declaration->update(['withdrawn_at' => $declaration->withdrawn_at ?? now()]);
        app(RecordAuditEvent::class)->handle('conflict.withdrawn', $declaration);

        return back();
    }

    /** Links the declaration to a record when the name (or email for a person) matches exactly. */
    private function match(string $type, string $label): ?int
    {
        $value = mb_strtolower(trim($label));

        $id = match ($type) {
            'venture' => Venture::whereRaw('lower(name) = ?', [$value])->orWhere('slug', $value)->value('id'),
            'team' => Team::whereRaw('lower(name) = ?', [$value])->orWhere('slug', $value)->value('id'),
            'organisation' => Organisation::whereRaw('lower(name) = ?', [$value])->orWhere('slug', $value)->value('id'),
            default => User::where('email', $value)->value('id'),
        };

        return is_numeric($id) ? (int) $id : null;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
