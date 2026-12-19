<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Protection\InvestorProtection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
                'passedOn' => $profile->readiness_passed_at?->format('j M Y'),
                // QA GE-030 Show the answers that were saved. A pass with nothing on file can only mean every answer was right.
                'answers' => $profile->readiness_answers
                    ?? ($profile->readiness_passed_at !== null ? array_map(fn (array $q): int => $q[2], InvestorProtection::questions()) : []),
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
        $data = $request->validate(InvestorProtection::rules($request->input('category')) + ['back' => ['nullable', 'string', 'max:200']], InvestorProtection::MESSAGES);

        [$passed, $results] = InvestorProtection::submit($user, $data);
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
