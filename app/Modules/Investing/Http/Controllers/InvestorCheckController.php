<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Protection\InvestorProtection;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S15.4 "Before you invest": category, knowledge check and optional net worth, before the first commitment. */
class InvestorCheckController extends Controller
{
    public function show(Request $request): Response
    {
        $profile = InvestorProfile::firstOrCreate(['user_id' => $this->user($request)->id]);

        return Inertia::render('investing/investor-check', [
            'categories' => InvestorProtection::CATEGORIES,
            'reasons' => InvestorProtection::REASONS,
            'questions' => array_map(fn (array $q): array => ['prompt' => $q[0], 'options' => $q[1]], InvestorProtection::questions()),
            'saved' => [
                'category' => $profile->investor_category, 'reasons' => $profile->category_reasons ?? [], 'netWorth' => $profile->net_worth,
                'passedOn' => $profile->readiness_passed_at?->toFormattedDateString(),
            ],
            'limit' => InvestorProtection::limit($this->user($request)),
            'warnPercent' => InvestorProtection::WARN_PERCENT,
            'results' => $request->session()->get('checkResults'),
            'back' => $this->safeBack($request->query('back')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $count = count(InvestorProtection::questions());
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(InvestorProtection::CATEGORIES))],
            'reasons' => ['array', Rule::requiredIf(fn (): bool => $request->input('category') === 'sophisticated'), 'min:'.($request->input('category') === 'sophisticated' ? 1 : 0)],
            'reasons.*' => [Rule::in(array_keys(InvestorProtection::REASONS))],
            'net_worth' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'answers' => ['required', 'array', 'size:'.$count],
            'answers.*' => ['required', 'integer', 'min:0', 'max:3'],
            'back' => ['nullable', 'string', 'max:200'],
        ], ['reasons.required' => 'Choose at least one reason you are a sophisticated investor, or choose "Everyday investor".',
            'reasons.min' => 'Choose at least one reason you are a sophisticated investor, or choose "Everyday investor".',
            'answers.size' => 'Answer every question.']);

        $answers = array_values(array_map('intval', $data['answers']));
        $results = [];
        foreach (InvestorProtection::questions() as $i => [, , $correct, $explanation]) {
            $results[] = ['correct' => ($answers[$i] ?? -1) === $correct, 'explanation' => $explanation];
        }
        $passed = collect($results)->every(fn (array $r): bool => $r['correct']);
        $profile = InvestorProfile::firstOrCreate(['user_id' => $user->id]);
        $profile->update([
            'investor_category' => $data['category'], 'category_reasons' => $data['category'] === 'sophisticated' ? array_values($data['reasons'] ?? []) : [],
            'net_worth' => $data['net_worth'] ?? null, 'readiness_answers' => $answers,
            'readiness_passed_at' => $passed ? ($profile->readiness_passed_at ?? now()) : $profile->readiness_passed_at,
        ]);
        app(RecordAuditEvent::class)->handle('investor.check', $profile, [], ['category' => $data['category'], 'passed' => $passed]);
        $request->session()->flash('checkResults', $results);
        if (! $passed) {
            throw ValidationException::withMessages(['answers' => 'Some answers are not right yet. Read the explanations and try again.']);
        }
        $back = $this->safeBack($data['back'] ?? null);

        return $back !== null ? redirect($back)->with('status', 'investor-check-passed') : back()->with('status', 'investor-check-passed');
    }

    /** Only a path on this site. */
    private function safeBack(mixed $back): ?string
    {
        return is_string($back) && preg_match('#^/[A-Za-z0-9/_-]*$#', $back) === 1 ? $back : null;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
