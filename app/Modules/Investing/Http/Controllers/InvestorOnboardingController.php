<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Investing\Support\InvestorOptions;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Platform\Billing\Pricing;
use App\Modules\Ventures\Enums\VentureStage;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** IN-01 investor type, IN-02 verification, IN-03 preferences, IN-04 membership. */
class InvestorOnboardingController extends Controller
{
    public const STEPS = ['type', 'checks', 'preferences'];

    public function show(Request $request, ?string $step = null): Response
    {
        $user = $this->investor($request);
        $profile = InvestorProfile::firstOrCreate(['user_id' => $user->id]);
        $done = $profile->completed_steps ?? [];
        if (! in_array($step, self::STEPS, true)) {
            $step = collect(self::STEPS)->first(fn (string $s): bool => ! in_array($s, $done, true)) ?? 'preferences';
        }

        return Inertia::render('investing/onboarding', [
            'step' => $step,
            'steps' => self::STEPS,
            'completed' => $done,
            'profile' => $profile->only(['investor_type', 'entity_name', 'income_band', 'net_worth_band', 'experience', 'quiz_answers', 'quiz_score', 'suggested_limit', 'source_of_funds', 'source_of_funds_detail', 'conflicts', 'sectors', 'stages', 'provinces', 'deal_types', 'ticket_min', 'ticket_max', 'impact_themes']),
            'verified' => $user->verified_at !== null,
            'onboarded' => $profile->onboarded_at !== null,
            'options' => [
                'types' => collect(InvestorOptions::TYPES)->map(fn (array $t, string $k): array => ['value' => $k, 'label' => $t[0], 'hint' => $t[1]])->values(),
                'incomeBands' => array_keys(InvestorOptions::INCOME_BANDS), 'netWorthBands' => array_keys(InvestorOptions::NET_WORTH_BANDS),
                'sources' => InvestorOptions::SOURCES_OF_FUNDS, 'dealTypes' => InvestorOptions::DEAL_TYPES, 'impactThemes' => InvestorOptions::IMPACT_THEMES,
                'quiz' => array_map(fn (array $q): array => ['prompt' => $q[0], 'options' => $q[1]], InvestorOptions::quiz()),
                'sectors' => ProfileWizardController::SECTORS, 'provinces' => Province::options(),
                'stages' => array_map(fn (VentureStage $s): string => $s->value, VentureStage::cases()),
            ],
            'matchCount' => $this->matchCount($request->only(['sectors', 'stages', 'provinces'])),
            'quizResult' => $request->session()->get('quizResult'),
        ]);
    }

    public function update(Request $request, string $step): RedirectResponse
    {
        abort_unless(in_array($step, self::STEPS, true), 404);
        $user = $this->investor($request);
        $profile = InvestorProfile::firstOrCreate(['user_id' => $user->id]);

        $data = match ($step) {
            'type' => $request->validate([
                'investor_type' => ['required', Rule::in(array_keys(InvestorOptions::TYPES))],
                'entity_name' => ['nullable', 'required_if:investor_type,fund,corporate,dfi,family_office', 'string', 'max:255'],
            ], ['entity_name.required_if' => 'Enter the name of the fund, company or institution.']),
            'checks' => $this->validateChecks($request, $profile),
            default => $request->validate([
                'sectors' => ['required', 'array', 'min:1'], 'sectors.*' => [Rule::in(ProfileWizardController::SECTORS)],
                'stages' => ['required', 'array', 'min:1'], 'stages.*' => [Rule::enum(VentureStage::class)],
                'provinces' => ['nullable', 'array'], 'provinces.*' => [Rule::enum(Province::class)],
                'deal_types' => ['required', 'array', 'min:1'], 'deal_types.*' => [Rule::in(InvestorOptions::DEAL_TYPES)],
                'ticket_min' => ['required', 'integer', 'min:100'], 'ticket_max' => ['required', 'integer', 'gte:ticket_min'],
                'impact_themes' => ['nullable', 'array'], 'impact_themes.*' => [Rule::in(InvestorOptions::IMPACT_THEMES)],
            ]),
        };

        $done = array_values(array_unique([...($profile->completed_steps ?? []), $step]));
        $complete = array_diff(self::STEPS, $done) === [];
        $profile->update($data + ['completed_steps' => $done, 'onboarded_at' => $complete ? ($profile->onboarded_at ?? now()) : null]);
        app(RecordAuditEvent::class)->handle('investor.onboarding_'.$step, $profile);

        if ($complete) {
            return to_route('investing.membership')->with('status', 'onboarded');
        }

        $index = (int) array_search($step, self::STEPS, true);

        return to_route('investing.onboarding', ['step' => self::STEPS[$index + 1] ?? 'preferences']);
    }

    public function membership(Request $request): Response
    {
        $user = $this->investor($request);
        $profile = InvestorProfile::firstOrCreate(['user_id' => $user->id]);
        $pricing = Pricing::all();

        return Inertia::render('investing/membership', [
            'plan' => $profile->plan, 'period' => $profile->plan_period, 'paymentStatus' => $profile->payment_status,
            'prices' => ['monthly' => (int) $pricing['investor_monthly'], 'yearly' => (int) $pricing['investor_yearly']],
            'saving' => max(0, (int) $pricing['investor_monthly'] * 12 - (int) $pricing['investor_yearly']),
            'fees' => config('ventures.fees'),
            'access' => ['dataRooms' => InvestorAccess::canOpenDataRooms($user), 'lockedReason' => InvestorAccess::lockedReason($user)],
        ]);
    }

    public function choosePlan(Request $request): RedirectResponse
    {
        $user = $this->investor($request);
        $data = $request->validate(['plan' => ['required', Rule::in(['free', 'member'])], 'period' => ['nullable', 'required_if:plan,member', Rule::in(['monthly', 'yearly'])]]);
        $profile = InvestorProfile::firstOrCreate(['user_id' => $user->id]);
        $before = $profile->only(['plan', 'plan_period']);

        if ($data['plan'] === 'member') {
            // Membership starts when the payment is confirmed (S5-A2).
            $profile->update(['plan_period' => $data['period'], 'payment_status' => 'due', 'plan_chosen_at' => now()]);
            app(RecordAuditEvent::class)->handle('investor.plan_chosen', $profile, $before, ['plan' => 'member', 'plan_period' => $data['period']]);

            return to_route('platform.billing.checkout', $data['period'] === 'yearly' ? 'investor_yearly' : 'investor_monthly');
        }

        $profile->update(['plan' => 'free', 'plan_period' => null, 'payment_status' => null, 'plan_chosen_at' => now()]);
        foreach (Subscription::where('user_id', $user->id)->where('status', 'active')->whereHas('plan', fn ($q) => $q->where('audience', 'investor'))->get() as $subscription) {
            app(Billing::class)->cancel($subscription);
        }
        app(RecordAuditEvent::class)->handle('investor.plan_chosen', $profile, $before, $profile->only(['plan', 'plan_period']));

        return back()->with('status', 'plan-saved');
    }

    /** @return array<string, mixed> */
    private function validateChecks(Request $request, InvestorProfile $profile): array
    {
        $quiz = InvestorOptions::quiz();
        $data = $request->validate([
            'income_band' => ['required', Rule::in(array_keys(InvestorOptions::INCOME_BANDS))],
            'net_worth_band' => ['required', Rule::in(array_keys(InvestorOptions::NET_WORTH_BANDS))],
            'experience' => ['required', Rule::in(['none', 'some', 'experienced'])],
            'quiz_answers' => ['required', 'array', 'size:'.count($quiz)],
            'quiz_answers.*' => ['required', 'integer', 'min:0', 'max:3'],
            'source_of_funds' => ['required', Rule::in(InvestorOptions::SOURCES_OF_FUNDS)],
            'source_of_funds_detail' => ['required', 'string', 'min:10', 'max:1000'],
            'conflicts' => ['required', 'array'],
            'conflicts.mentor' => ['required', 'boolean'],
            'conflicts.related' => ['required', 'boolean'],
            'conflicts.competitor' => ['required', 'boolean'],
            'conflicts.details' => ['nullable', 'required_if:conflicts.related,true', 'string', 'max:1000'],
            'risk_acknowledged' => ['accepted'],
        ], ['risk_acknowledged.accepted' => 'Please confirm that you understand the risks.', 'source_of_funds_detail.min' => 'Tell us a little more about where the money comes from.']);

        $answers = array_values($data['quiz_answers']);
        $score = 0;
        $results = [];
        foreach ($quiz as $i => [$prompt, $options, $correct, $explanation]) {
            $right = (int) ($answers[$i] ?? -1) === $correct;
            $score += $right ? 1 : 0;
            $results[] = ['correct' => $right, 'explanation' => $explanation];
        }
        $request->session()->flash('quizResult', ['score' => $score, 'total' => count($quiz), 'results' => $results]);
        unset($data['risk_acknowledged']);

        return $data + ['quiz_score' => $score, 'suggested_limit' => InvestorOptions::suggestedLimit($profile->investor_type, $data['income_band'], $data['net_worth_band'])];
    }

    /** @param  array<string, mixed>  $filters */
    private function matchCount(array $filters): int
    {
        return Venture::where('status', '!=', VentureStatus::Draft->value)
            ->when(! empty($filters['sectors']), fn ($q) => $q->whereIn('sector', (array) $filters['sectors']))
            ->when(! empty($filters['stages']), fn ($q) => $q->whereIn('stage', (array) $filters['stages']))
            ->when(! empty($filters['provinces']), fn ($q) => $q->whereIn('province', (array) $filters['provinces']))
            ->count();
    }

    private function investor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole(Role::Investor->value), 403, 'Add the Investor role in settings first.');

        return $user;
    }
}
