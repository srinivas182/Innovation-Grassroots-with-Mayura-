<?php

namespace App\Modules\Ecosystem\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Mentorship\Models\JobApplication;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Public impact figures: totals only, never names or personal data. Cached for
 * 10 minutes. Figures whose source arrives in a later sprint are reported as 0
 * rather than estimated, so the public page is always honest.
 */
class ImpactMetrics
{
    public const CACHE_SECONDS = 600;

    /**
     * @param  array{province?: string|null, sector?: string|null}  $filters
     * @return array<string, int>
     */
    public function totals(array $filters = []): array
    {
        $province = $filters['province'] ?? null;
        $sector = $filters['sector'] ?? null;
        $key = 'impact:v3:'.self::generation().':'.($province ?? 'all').':'.($sector ?? 'all');

        return Cache::remember($key, self::CACHE_SECONDS, fn (): array => [
            // People
            'learners' => Enrollment::distinct()->count('user_id'),
            'certificates' => Certificate::count(),
            // Mentors listed in the directory: every vetting step passed and onboarding finished.
            'vettedMentors' => MentorVetting::listed()->count(),
            // Teams with an active mentor right now.
            'teamsGuided' => Mentorship::where('status', 'active')->distinct()->count('team_id'),
            // Venture-based figures follow the province and sector filters.
            'venturesRegistered' => $this->ventures($province, $sector)->where('status', '!=', VentureStatus::Draft->value)->count(),
            // Funding, jobs and exits are reported from S4 onwards (raises and progress updates).
            // S6-C2: rounds closed by founders and verified by staff.
            'projectsFunded' => FundingRound::verified()->whereIn('venture_id', $this->ventures($province, $sector)->select('id'))->distinct()->count('venture_id'),
            'investmentRaised' => (int) FundingRound::verified()->whereIn('venture_id', $this->ventures($province, $sector)->select('id'))->sum('total_raised'),
            // S6-B2: hires confirmed by both the venture and the person.
            'jobsCreated' => JobApplication::confirmedHires()->whereHas('job', fn ($q) => $q->whereIn('venture_id', $this->ventures($province, $sector)->select('id')))->count(),
            // S7-C2: exits confirmed by staff.
            'exits' => VentureExit::where('status', 'checked')->whereIn('venture_id', $this->ventures($province, $sector)->select('id'))->count(),
            'mentorsJoined' => User::role(Role::Mentor->value)->count(),
        ]);
    }

    /** ★ S8-A1 A checked result clears every cached view of the figures at once. */
    public static function refresh(): void
    {
        Cache::forever('impact:generation', self::generation() + 1);
    }

    public static function generation(): int
    {
        return (int) Cache::get('impact:generation', 0);
    }

    /** @return Builder<Venture> */
    private function ventures(?string $province, ?string $sector): Builder
    {
        return Venture::query()
            ->when($province, fn (Builder $q, string $p) => $q->where('province', $p))
            ->when($sector, fn (Builder $q, string $s) => $q->where('sector', $s));
    }
}
