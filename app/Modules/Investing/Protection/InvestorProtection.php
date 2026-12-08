<?php

namespace App\Modules\Investing\Protection;

use App\Models\User;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Support\InvestorOptions;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Validation\Rule;

/**
 * S15.4 Investor protection, catching up with Crowdcube and the EU crowdfunding rules (ECSP): before
 * the first commitment each investor declares a category (sophisticated, with reasons, or everyday)
 * and passes a short knowledge check about unlisted shares, escrow and loss. A commitment of more
 * than 5% of the net worth they gave us is warned about, never blocked.
 */
final class InvestorProtection
{
    public const CATEGORIES = [
        'sophisticated' => 'Sophisticated: I meet at least one of the criteria below',
        'everyday' => 'Everyday investor: I do not meet these criteria',
    ];

    public const REASONS = [
        'income' => 'My income was R1 million or more in each of the last two years',
        'assets' => 'My net assets are R10 million or more, not counting my home',
        'professional' => 'I work, or worked in the last two years, in investing or corporate finance',
        'unlisted' => 'I made two or more investments in unlisted companies in the last two years',
        'director' => 'I am a director of a company with yearly turnover of R10 million or more',
    ];

    public const WARN_PERCENT = 5;

    public const MESSAGES = [
        'reasons.required' => 'Choose at least one reason you are a sophisticated investor, or choose "Everyday investor".',
        'reasons.min' => 'Choose at least one reason you are a sophisticated investor, or choose "Everyday investor".',
        'answers.size' => 'Answer every question.',
    ];

    /** @return array<string, list<mixed>> */
    public static function rules(mixed $category): array
    {
        $sophisticated = $category === 'sophisticated';

        return [
            'category' => ['required', Rule::in(array_keys(self::CATEGORIES))],
            'reasons' => ['array', Rule::requiredIf($sophisticated), 'min:'.($sophisticated ? 1 : 0)],
            'reasons.*' => [Rule::in(array_keys(self::REASONS))],
            'net_worth' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'answers' => ['required', 'array', 'size:'.count(self::questions())],
            'answers.*' => ['required', 'integer', 'min:0', 'max:3'],
        ];
    }

    /**
     * The knowledge check: [question, options, correct index, explanation]. Every answer must be right.
     *
     * @return list<array{0: string, 1: list<string>, 2: int, 3: string}>
     */
    public static function questions(): array
    {
        return [
            ['You invest in an unlisted start-up. When can you usually sell your shares?', ['Any day, like shares on the JSE', 'Only if the company is sold, lists or raises a new round, which can take years', 'After 30 days'], 1,
                'Unlisted shares have no market. Expect to hold them for five to ten years, perhaps longer.'],
            ['Where does your money go when you commit through Grassroots Enterprise?', ['To Grassroots Enterprise', 'Straight to the founders', 'To a licensed escrow partner, released to the venture only when our team verifies the round (and, for large raises, each milestone)'], 2,
                'The platform never holds investors\' money. The escrow partner releases it under the rules you agreed to.'],
            ['If the business fails, what can happen to your investment?', ['You can lose all of it', 'The escrow partner repays you', 'The platform repays you'], 0,
                'Escrow protects your money until it is released. After that, if the business fails, you can lose everything you invested.'],
            ['What should you invest in start-ups?', ['Savings you may need in the next few years', 'Only money you can afford to lose, spread across several businesses', 'Money borrowed for the purpose'], 1,
                'Most start-ups fail; a few succeed. Spreading small amounts limits the damage of any one failure.'],
        ];
    }

    public static function profile(User $user): ?InvestorProfile
    {
        return InvestorProfile::where('user_id', $user->id)->first();
    }

    public static function ready(User $user): bool
    {
        $profile = self::profile($user);

        return $profile !== null && $profile->investor_category !== null && $profile->readiness_passed_at !== null;
    }

    /** Why the investor cannot commit yet, or null. */
    public static function blocks(User $user): ?string
    {
        return self::ready($user) ? null : 'Before your first investment, complete the short investor check under "Before you invest".';
    }

    /** 5% of the net worth the investor gave (the exact figure, or their band); null when they gave none or invest for an institution. */
    public static function limit(User $user): ?int
    {
        $profile = self::profile($user);
        if ($profile === null || in_array($profile->investor_type, InvestorOptions::INSTITUTIONAL, true)) {
            return null;
        }
        $worth = $profile->net_worth ?? (InvestorOptions::NET_WORTH_BANDS[$profile->net_worth_band ?? ''] ?? null);

        return $worth === null || $worth <= 0 ? null : (int) floor($worth * self::WARN_PERCENT / 100);
    }

    /** The warning for a commitment above the limit, or null. */
    public static function warning(User $user, int $amount): ?string
    {
        $limit = self::limit($user);

        return $limit !== null && $amount > $limit
            ? 'R'.number_format($amount, 0, '.', ' ').' is more than '.self::WARN_PERCENT.'% of the net worth you gave us (5% is R'.number_format($limit, 0, '.', ' ').'). You could lose all of it. Tick the box to confirm you still want to go ahead.'
            : null;
    }

    /**
     * Records the investor check (website and app): marks the answers and saves the category, reasons
     * and net worth. Passed once means passed; a later failed attempt does not undo it.
     *
     * @param  array{category: string, reasons?: list<string>|null, net_worth?: int|null, answers: array<int|string, int|string>}  $data
     * @return array{0: bool, 1: list<array{correct: bool, explanation: string}>}
     */
    public static function submit(User $user, array $data): array
    {
        $answers = array_values(array_map('intval', $data['answers']));
        $results = [];
        foreach (self::questions() as $i => [, , $correct, $explanation]) {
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

        return [$passed, $results];
    }
}
