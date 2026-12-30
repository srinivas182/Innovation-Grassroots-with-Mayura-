<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorFund;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\RecordSignature;
use App\Modules\Mentorship\Models\TeamPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * S42 What a mentorship can prove, item by item, and who has signed each:
 *
 * - The agreement: the accepted application, the terms both saw, and both profiles. Both sides click to sign.
 * - The plan and each finished milestone: already signed by both on the Plan tab.
 * - Money: requests the mentor paid and the team confirmed received; what the mentor put in, and whether HQ checked the receipt.
 * - Hours: one statement a month of finished sessions. Both sides click to sign.
 *
 * A click-to-sign keeps the words signed and their SHA-256 fingerprint. If the words change later (a session is added
 * to a signed month), the item shows as changed and asks for signatures again.
 *
 * @phpstan-type Signer array{name: string, at: string, current: bool}|null
 * @phpstan-type Item array{key: string, group: string, title: string, statement: string, signable: bool, team: Signer, mentor: Signer, note: string|null, needsPrototype?: bool}
 */
final class MentorshipEvidence
{
    public const GROUPS = ['agreement' => 'Agreement', 'plan' => 'Project plan', 'milestones' => 'Milestones', 'journey' => 'Journey steps', 'money' => 'Money', 'hours' => 'Hours'];

    /** @return list<Item> */
    public static function items(Mentorship $m): array
    {
        $m->loadMissing('team.members', 'mentor');
        $signed = RecordSignature::with('user:id,name')->where('mentorship_id', $m->id)->get()->groupBy('item');
        $tz = 'Africa/Johannesburg';
        $fmt = fn (?Carbon $at): string => $at?->copy()->setTimezone($tz)->format('j M Y H:i') ?? '';
        $items = [];

        // The agreement, signed here by both.
        $items[] = self::clickToSign($m, 'agreement', 'agreement', 'The mentorship agreement', self::agreement($m), $signed->get('agreement'), $fmt);

        // The plan, signed on the Plan tab.
        $plan = TeamPlan::where('team_id', $m->team_id)->first();
        $milestones = PlanMilestone::with('tasks')->where('team_id', $m->team_id)->orderBy('position')->get();
        if ($plan !== null && $milestones->isNotEmpty()) {
            $items[] = ['key' => 'plan', 'group' => 'plan', 'title' => 'Project plan, version '.$plan->version,
                'statement' => $milestones->map(fn (PlanMilestone $p): string => '- '.$p->title.($p->due_on ? ' (due '.$p->due_on->format('j M Y').')' : ''))->implode("\n"),
                'signable' => false, 'team' => self::by($plan->team_signed_by, $plan->team_signed_at, $fmt), 'mentor' => self::by($plan->mentor_signed_by, $plan->mentor_signed_at, $fmt),
                'note' => 'Signed on the Plan tab. Changing a milestone asks for both signatures again.'];
        }
        foreach ($milestones->where('status', 'done') as $p) {
            $items[] = ['key' => 'milestone:'.$p->id, 'group' => 'milestones', 'title' => $p->title,
                'statement' => ($p->done_when ? 'Done when: '.$p->done_when."\n" : '').$p->tasks->map(fn ($t): string => '- '.$t->title)->implode("\n"),
                'signable' => false, 'team' => self::by($p->team_signed_by, $p->team_signed_at, $fmt), 'mentor' => self::by($p->mentor_signed_by, $p->mentor_signed_at, $fmt), 'note' => null];
        }

        // S47 Journey steps both sides confirm: prototype complete, moved to Venture Builder. Certificates follow.
        foreach (JourneyCertificates::confirmable($m) as $step) {
            $item = self::clickToSign($m, $step['key'], 'journey', $step['title'], $step['statement'], $signed->get($step['key']), $fmt);
            if (! $step['ready']) {
                $item['signable'] = false;
                $item['note'] = $step['why'];
            }
            $item['needsPrototype'] = $step['needsPrototype'];
            $items[] = $item;
        }

        // Money: confirmed on both sides in the money requests; HQ checks the mentor's receipts.
        foreach (MoneyRequest::where('team_id', $m->team_id)->where('mentor_id', $m->mentor_id)->whereIn('status', ['paid', 'received'])->orderBy('paid_at')->get() as $r) {
            $items[] = ['key' => 'money:'.$r->id, 'group' => 'money', 'title' => 'R'.number_format($r->amount, 0, '.', ' ').' for '.$r->purpose,
                'statement' => 'Paid '.($r->paid_on?->format('j M Y') ?? '').' to '.($r->payee === 'supplier' ? ($r->supplier_name ?? 'the supplier') : 'the team lead').'.',
                'signable' => false, 'team' => $r->received_at !== null ? ['name' => 'Confirmed received', 'at' => $fmt($r->received_at), 'current' => true] : null,
                'mentor' => $r->paid_at !== null ? ['name' => 'Marked paid', 'at' => $fmt($r->paid_at), 'current' => true] : null, 'note' => null];
        }
        foreach (MentorInvestment::where('team_id', $m->team_id)->where('mentor_id', $m->mentor_id)->whereNotIn('id', MoneyRequest::where('team_id', $m->team_id)->whereNotNull('mentor_investment_id')->pluck('mentor_investment_id'))->orderBy('spent_on')->get() as $i) {
            $items[] = ['key' => 'investment:'.$i->id, 'group' => 'money', 'title' => 'R'.number_format($i->amount, 0, '.', ' ').' put in by the mentor',
                'statement' => $i->description.' ('.$i->spent_on->format('j M Y').')'.($i->mentor_fund_id !== null && ($f = MentorFund::find($i->mentor_fund_id)) !== null ? '. Paid from “'.$f->name.'”, funded by '.$f->funderName().'.' : ''),
                'signable' => false, 'team' => null,
                'mentor' => ['name' => $m->mentor->name, 'at' => $i->spent_on->format('j M Y'), 'current' => true],
                'note' => $i->verified_at !== null ? 'Receipt checked by HQ on '.$i->verified_at->format('j M Y') : 'Receipt not checked yet'];
        }

        // Hours: one statement per month of finished sessions, signed here by both.
        $sessions = Meeting::where('team_id', $m->team_id)->where('status', 'completed')->orderBy('starts_at')->get();
        foreach ($sessions->groupBy(fn (Meeting $s): string => $s->starts_at->copy()->setTimezone($tz)->format('Y-m')) as $month => $list) {
            $minutes = (int) $list->sum('minutes');
            $hours = round($minutes / 60, 1);
            $statement = 'Mentoring in '.Carbon::parse($month.'-01')->format('F Y').': '.$list->count().' '.($list->count() === 1 ? 'session' : 'sessions').', '.$hours.' '.($hours == 1.0 ? 'hour' : 'hours')."\n"
                .$list->map(fn (Meeting $s): string => '- '.$s->starts_at->copy()->setTimezone($tz)->format('j M H:i').', '.$s->minutes.' minutes')->implode("\n");
            $items[] = self::clickToSign($m, 'hours:'.$month, 'hours', 'Hours, '.Carbon::parse($month.'-01')->format('F Y'), $statement, $signed->get('hours:'.$month), $fmt);
        }

        return $items;
    }

    public static function side(User $user, Mentorship $m): ?string
    {
        return $m->mentor_id === $user->id ? 'mentor' : ($m->team->isMember($user) ? 'team' : null);
    }

    /** Click-to-sign an agreement or hours statement as it reads now. */
    public static function sign(Mentorship $m, string $key, User $user, ?string $ip, ?string $agent): void
    {
        $side = self::side($user, $m);
        abort_if($side === null, 403);
        $item = collect(self::items($m))->firstWhere('key', $key);
        abort_unless(is_array($item) && $item['signable'], 404);
        RecordSignature::updateOrCreate(['mentorship_id' => $m->id, 'item' => $key, 'side' => $side], [
            'user_id' => $user->id, 'statement' => $item['statement'], 'statement_hash' => hash('sha256', $item['statement']),
            'signed_at' => now(), 'ip_address' => $ip, 'user_agent' => $agent === null ? null : mb_substr($agent, 0, 255),
        ]);
        TeamPlanBoard::log($m->team, $user, 'signed “'.$item['title'].'” for the mentorship record');
        JourneyCertificates::afterSignature($m, $key);
    }

    /**
     * Totals for the record's cover and its public check page: no amounts, bank or contact details.
     *
     * @return array{team: string, mentor: string, since: string, items: int, signed: int, sessions: int, hours: float, milestones: int}
     */
    public static function summary(Mentorship $m): array
    {
        $items = self::items($m);
        $sessions = Meeting::where('team_id', $m->team_id)->where('status', 'completed')->get(['minutes']);

        return ['team' => $m->team->name, 'mentor' => $m->mentor->name, 'since' => $m->started_at->format('j M Y'),
            'items' => count($items), 'signed' => count(array_filter($items, fn (array $i): bool => self::complete($i))),
            'sessions' => $sessions->count(), 'hours' => round($sessions->sum('minutes') / 60, 1),
            'milestones' => count(array_filter($items, fn (array $i): bool => $i['group'] === 'milestones'))];
    }

    /** @param  Item  $i */
    public static function complete(array $i): bool
    {
        return match ($i['group']) {
            'money' => str_starts_with($i['key'], 'investment:') ? $i['mentor'] !== null : $i['team'] !== null && $i['mentor'] !== null,
            default => ($i['team']['current'] ?? false) && ($i['mentor']['current'] ?? false),
        };
    }

    public static function agreement(Mentorship $m): string
    {
        $request = MentorshipRequest::where('team_id', $m->team_id)->where('mentor_id', $m->mentor_id)->where('status', 'accepted')->latest('id')->first();
        $terms = $request === null ? [] : ($request->offer_terms ?? []);
        $profile = MentorProfile::where('user_id', $m->mentor_id)->first();
        $lines = [
            'Mentorship between '.$m->team->name.' and '.$m->mentor->name.', started '.$m->started_at->format('j M Y').'.',
            'Team members: '.$m->team->members->pluck('name')->implode(', ').'.',
            'Mentor: '.$m->mentor->name.($profile?->headline ? ', '.$profile->headline : '').'.',
        ];
        if ($request !== null) {
            $lines[] = 'Application sent '.$request->submitted_at->format('j M Y').' and accepted '.($request->responded_at?->format('j M Y') ?? $m->started_at->format('j M Y')).'.';
        }
        if ($terms !== []) {
            // Retest 27 Dec: the terms read as plain sentences, not as a list of stored field names.
            $lines[] = 'Terms both saw: '.(is_string($terms['summary'] ?? null) && $terms['summary'] !== '' ? $terms['summary'] : 'as in the mentor\'s offer.');
            if (! empty($terms['services']) && is_array($terms['services'])) {
                $lines[] = 'Help the mentor offers: '.implode(', ', $terms['services']).'.';
            }
            if (is_string($terms['notes'] ?? null) && trim($terms['notes']) !== '') {
                $lines[] = 'Mentor\'s note: '.trim($terms['notes']);
            }
        } else {
            $lines[] = 'Terms: mentoring with nothing asked in return.';
        }
        // S45 Whose name any stake under these terms goes under: the funder, or the mentor with their own money.
        $lines[] = Funds::stakeSentence($m);
        $lines[] = 'Both sides agree to meet as planned, keep each other’s information private, and record money and hours here.';

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, RecordSignature>|null  $sigs
     * @return Item
     */
    private static function clickToSign(Mentorship $m, string $key, string $group, string $title, string $statement, $sigs, callable $fmt): array
    {
        $hash = hash('sha256', $statement);
        $one = function (string $side) use ($sigs, $hash, $fmt): ?array {
            $s = $sigs?->firstWhere('side', $side);

            return $s === null ? null : ['name' => $s->user->name, 'at' => $fmt($s->signed_at), 'current' => $s->statement_hash === $hash];
        };
        $team = $one('team');
        $mentor = $one('mentor');
        $changed = ($team !== null && ! $team['current']) || ($mentor !== null && ! $mentor['current']);

        return ['key' => $key, 'group' => $group, 'title' => $title, 'statement' => $statement, 'signable' => true, 'team' => $team, 'mentor' => $mentor,
            'note' => $changed ? 'Changed since it was signed: sign again.' : null];
    }

    /** @return Signer */
    private static function by(?int $userId, ?Carbon $at, callable $fmt): ?array
    {
        return $userId === null || $at === null ? null : ['name' => (string) User::whereKey($userId)->value('name'), 'at' => $fmt($at), 'current' => true];
    }
}
