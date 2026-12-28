<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Ai\AiPrompts;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Enums\DealType;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\MentorshipHistory;
use App\Modules\Ventures\Support\ReadinessScore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** FO-04 Pitch builder. Readiness score and mentorship history attach automatically. */
class PitchController extends Controller
{
    public const READY_SCORE = 70;

    public function edit(Venture $venture, DocumentStorage $storage): Response
    {
        Gate::authorize('update', $venture);
        $pitch = $this->pitch($venture);
        $pitch->load('deck');

        return Inertia::render('ventures/pitch', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name, 'tagline' => $venture->tagline],
            'pitch' => [
                'sections' => collect(Pitch::SECTIONS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label, 'value' => $pitch->{$key} ?? ''])->values(),
                'dealType' => $pitch->deal_type?->value, 'amount' => $pitch->amount, 'terms' => $pitch->terms ?? (object) [],
                'useOfFunds' => $pitch->use_of_funds ?? [], 'videos' => $pitch->videos ?? [], 'status' => $pitch->status,
                'deck' => $pitch->deck === null ? null : ['name' => $pitch->deck->original_name, 'url' => $storage->temporaryLink($pitch->deck)],
            ],
            'dealTypes' => array_map(fn (DealType $t): array => ['value' => $t->value, 'label' => $t->label()], DealType::cases()),
            'readiness' => ReadinessScore::for($venture, $pitch),
            'readyScore' => self::READY_SCORE,
            'mentorship' => MentorshipHistory::for($venture),
            'fees' => config('ventures.fees'),
            // S9.2 the latest draft, or the version a founder edited and kept.
            'gaps' => ($gaps = AiInteraction::where('subject_type', $venture->getMorphClass())->where('subject_id', $venture->id)->where('purpose', 'readiness_gaps')
                ->whereIn('status', [AiInteraction::DRAFT, AiInteraction::APPROVED])->latest('id')->first()) === null ? null
                : ['id' => $gaps->id, 'output' => $gaps->final_output ?? $gaps->output, 'kept' => $gaps->status === AiInteraction::APPROVED, 'mine' => $gaps->user_id === auth()->id()],
            'prototype' => PrototypeEvidence::where('venture_id', $venture->id)->orderBy('level')->get()->map(fn (PrototypeEvidence $p): array => $p->toCard())->values(),
            'prototypeLevels' => PrototypeEvidence::LEVELS,
            'approval' => ['approved' => $pitch->mentor_approved_at?->format('j M Y'), 'requested' => $pitch->approval_requested_at?->format('j M Y')],
        ]);
    }

    public const GAPS_PROMPT = 'You coach young South African founders. You get a readiness score with its parts (points earned and points possible) and the founders\' pitch. '
        .'In plain English and under 200 words, explain the three gaps that would raise the score most, in order, each with one concrete next step. '
        .'Be encouraging and specific. Do not invent facts about the venture.';

    /** S5-B2 AI explanation of the readiness gaps, for the founders only. */
    public function explainGaps(Request $request, Venture $venture, AiAssistant $ai): RedirectResponse
    {
        Gate::authorize('update', $venture);
        /** @var User $user */
        $user = $request->user();
        $pitch = $this->pitch($venture);
        $readiness = ReadinessScore::for($venture, $pitch);
        $input = 'Score: '.$readiness['score']."/100\nParts:\n".collect($readiness['parts'])->map(fn ($p): string => '- '.json_encode($p))->implode("\n");
        foreach (Pitch::SECTIONS as $key => $label) {
            $input .= "\n\n".$label.":\n".($pitch->{$key} ?? '(empty)');
        }
        AiInteraction::where('subject_type', $venture->getMorphClass())->where('subject_id', $venture->id)->where('purpose', 'readiness_gaps')
            ->where('status', AiInteraction::DRAFT)->get()->each(fn (AiInteraction $i) => $ai->discard($i, $user));
        $ai->draft('readiness_gaps', AiPrompts::get('readiness_gaps'), $input, $user, $venture);

        return back();
    }

    public function dismissGaps(Request $request, Venture $venture, AiInteraction $interaction, AiAssistant $ai): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless($interaction->subject_type === $venture->getMorphClass() && $interaction->subject_id === $venture->id && $interaction->status === AiInteraction::DRAFT, 404);
        /** @var User $user */
        $user = $request->user();
        $ai->discard($interaction, $user);

        return back();
    }

    public function updateStory(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $rules = [];
        foreach (array_keys(Pitch::SECTIONS) as $key) {
            $rules[$key] = ['nullable', 'string', 'max:4000'];
        }
        $this->pitch($venture)->update($request->validate($rules));

        return back()->with('status', 'pitch-saved');
    }

    public function updateDeal(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);

        $base = $request->validate([
            'deal_type' => ['required', Rule::enum(DealType::class)],
            'amount' => ['required', 'integer', 'min:1000', 'max:5000000000'],
            'terms' => ['required', 'array'],
            'use_of_funds' => ['required', 'array', 'min:1', 'max:10'],
            'use_of_funds.*.label' => ['required', 'string', 'max:80'],
            'use_of_funds.*.amount' => ['required', 'integer', 'min:1'],
        ], [], ['use_of_funds.*.label' => 'item', 'use_of_funds.*.amount' => 'amount']);

        $type = DealType::from($base['deal_type']);
        $rules = [];
        foreach ($type->termRules() as $field => $fieldRules) {
            $rules['terms.'.$field] = $fieldRules;
        }
        $terms = $request->validate($rules)['terms'] ?? [];

        /** @var list<array{label: string, amount: int|string}> $uses */
        $uses = $base['use_of_funds'];
        $total = array_sum(array_map(fn (array $u): int => (int) $u['amount'], $uses));
        if ($total !== (int) $base['amount']) {
            throw ValidationException::withMessages(['use_of_funds' => 'Use of funds adds up to R'.number_format($total, 0, '.', ' ').', but you are raising R'.number_format((int) $base['amount'], 0, '.', ' ').'. They must match.']);
        }

        $this->pitch($venture)->update([
            'deal_type' => $type,
            'amount' => (int) $base['amount'],
            'terms' => array_map(fn ($v): int|float => str_contains((string) $v, '.') ? (float) $v : (int) $v, array_intersect_key((array) $terms, $type->termRules())),
            'use_of_funds' => array_map(fn (array $u): array => ['label' => (string) $u['label'], 'amount' => (int) $u['amount']], $uses),
        ]);

        return back()->with('status', 'deal-saved');
    }

    public function uploadDeck(Request $request, Venture $venture, DocumentStorage $storage): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $request->validate(['deck' => ['required', 'file', 'mimes:pdf', 'max:'.DocumentStorage::MAX_KILOBYTES]], ['deck.mimes' => 'Upload your pitch deck as a PDF.']);

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('deck');
        $folder = $venture->folders()->where('name', 'Company')->first();
        $document = $storage->store($file, $venture, $user, $folder);

        $pitch = $this->pitch($venture);
        $old = $pitch->deck;
        $pitch->update(['deck_document_id' => $document->id]);
        if ($old !== null) {
            $storage->delete($old);
        }

        return back()->with('status', 'deck-uploaded');
    }

    public function updateVideos(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $data = $request->validate([
            'videos' => ['present', 'array', 'max:'.Pitch::MAX_VIDEOS],
            'videos.*' => ['required', 'url:https', 'max:300', 'regex:/^https:\/\/(www\.)?(youtube\.com|youtu\.be|vimeo\.com)\//'],
        ], ['videos.*.regex' => 'Use a YouTube or Vimeo link.', 'videos.max' => 'Add up to three short videos.']);

        $this->pitch($venture)->update(['videos' => array_values($data['videos'])]);

        return back();
    }

    public function markReady(Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $pitch = $this->pitch($venture);
        $score = ReadinessScore::for($venture, $pitch)['score'];

        if ($pitch->completedSections() < count(Pitch::SECTIONS) || ! $pitch->hasDeal() || $score < self::READY_SCORE) {
            return back()->withErrors(['ready' => 'Complete every section and the deal terms, and reach a readiness score of '.self::READY_SCORE.' or more.']);
        }

        if (VentureBuilder::needsCertificate($venture)) {
            return back()->withErrors(['ready' => VentureBuilder::LOCKED]);
        }

        $pitch->update(['status' => 'ready', 'ready_at' => now()]);

        return back()->with('status', 'pitch-ready');
    }

    private function pitch(Venture $venture): Pitch
    {
        return Pitch::firstOrCreate(['venture_id' => $venture->id]);
    }
}
