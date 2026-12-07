<?php

namespace App\Modules\Investing\Support;

/** Investor types, bands, risk quiz and preferences used during onboarding. */
final class InvestorOptions
{
    public const TYPES = [
        'angel' => ['Individual angel investor', 'You invest your own money in early-stage businesses.'],
        'sophisticated' => ['Sophisticated or experienced investor', 'You invest regularly and understand early-stage risk.'],
        'fund' => ['Fund or venture capital', 'You invest on behalf of a fund or partnership.'],
        'corporate' => ['Corporate (ESD or venture arm)', 'Your company invests in or supports small businesses.'],
        'dfi' => ['Development finance institution', 'A public or development funder.'],
        'family_office' => ['Family office', 'You invest for a family.'],
    ];

    /** Types that do not get a suggested personal limit. */
    public const INSTITUTIONAL = ['fund', 'corporate', 'dfi', 'family_office'];

    /** Band => midpoint in rand. */
    public const INCOME_BANDS = ['under_250k' => 150000, '250k_750k' => 500000, '750k_1_5m' => 1100000, '1_5m_5m' => 3000000, 'over_5m' => 6000000];

    public const NET_WORTH_BANDS = ['under_1m' => 500000, '1m_5m' => 3000000, '5m_20m' => 12000000, 'over_20m' => 25000000];

    public const SOURCES_OF_FUNDS = ['salary', 'business_income', 'investments', 'inheritance', 'sale_of_asset', 'fund_capital', 'company_funds', 'other'];

    public const DEAL_TYPES = ['equity', 'crowdfunding', 'convertible_note', 'revenue_share'];

    public const IMPACT_THEMES = ['youth_jobs', 'women_founders', 'township_economy', 'rural_development', 'climate', 'education', 'health', 'food_security'];

    /**
     * Risk quiz: [question, options, correct index, explanation].
     *
     * @return list<array{0: string, 1: list<string>, 2: int, 3: string}>
     */
    public static function quiz(): array
    {
        return [
            ['If an early-stage business fails, what usually happens to your investment?', ['You get it all back', 'You can lose all of it', 'The platform repays you'], 1, 'Most early-stage businesses fail. Only invest money you can afford to lose completely.'],
            ['How easily can you sell shares in a private start-up?', ['Any time, like listed shares', 'Usually not until a sale or new round, which can take years', 'Within 30 days'], 1, 'Private shares are illiquid: plan to hold them for five to ten years.'],
            ['What is a sensible way to invest in start-ups?', ['Put everything in one business', 'Spread small amounts across several businesses', 'Borrow to invest'], 1, 'Spreading investments reduces the impact of any one failure.'],
            ['What happens to your percentage when a company raises more money later?', ['It can get smaller (dilution)', 'It always stays the same', 'It grows automatically'], 0, 'New shares for new investors usually reduce your percentage unless you invest again.'],
            ['Who checks a business before you invest?', ['Only the platform', 'You should do your own checks as well', 'Nobody needs to'], 1, 'Platform checks and risk grades help, but they are not advice. Do your own due diligence.'],
        ];
    }

    /** Educational suggestion: at most 10% of yearly income or 5% of net worth, whichever is higher. */
    public static function suggestedLimit(?string $type, ?string $income, ?string $netWorth): ?int
    {
        if ($type === null || in_array($type, self::INSTITUTIONAL, true)) {
            return null;
        }

        $fromIncome = (int) round((self::INCOME_BANDS[$income] ?? 0) * 0.10);
        $fromWorth = (int) round((self::NET_WORTH_BANDS[$netWorth] ?? 0) * 0.05);

        return max($fromIncome, $fromWorth) ?: null;
    }
}
