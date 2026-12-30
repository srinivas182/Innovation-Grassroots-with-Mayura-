<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\RecordSignature;
use App\Modules\Platform\Achievements\Achievement;
use App\Modules\Platform\Achievements\Achievements;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * S47 Certificates for each step of the journey (minutes 23 Dec, points 5 and 6), each with a code anyone can check:
 *
 * - Profile complete: when the person finishes their profile.
 * - Mentor onboarding: the course certificate (already issued by the Learning Academy).
 * - Mentorship accepted: the team applied with the terms and the mentor accepted; to every member and the mentor,
 *   with an Acceptance certificate PDF (learner, mentor, project, terms, date).
 * - Milestone completed: when the team signs it as done and the mentor approves and signs.
 * - Prototype complete and moved to Venture Builder: both sides confirm on the Record tab; then issued to all.
 *
 * Issuing is idempotent: one certificate per person, type and subject.
 */
final class JourneyCertificates
{
    public const ISSUER = 'Grassroots Enterprise';

    public static function profileComplete(User $user): void
    {
        self::once($user, 'profile_complete', 'Profile completed', $user, $user->name);
    }

    public static function accepted(MentorshipRequest $r, Mentorship $m): void
    {
        $title = 'Mentorship accepted: '.$m->team->name.' with '.$m->mentor->name;
        foreach (self::people($m) as $person) {
            self::once($person, 'mentorship_accepted', $title, $r, $m->team->name);
        }
    }

    public static function milestoneDone(PlanMilestone $p): void
    {
        $m = Workspace::mentorship($p->team);
        if ($m === null || $p->status !== 'done') {
            return;
        }
        foreach (self::people($m) as $person) {
            self::once($person, 'milestone_done', 'Milestone completed: '.$p->title, $p, $m->team->name);
        }
    }

    /**
     * Journey steps the two sides confirm on the Record tab, and whether each can be confirmed yet.
     *
     * @return list<array{key: string, title: string, statement: string, ready: bool, why: string|null, needsPrototype: bool}>
     */
    public static function confirmable(Mentorship $m): array
    {
        $ventureIds = Venture::where('team_id', $m->team_id)->pluck('id');
        // S58 Issues 30 Dec: the team can record it in the workspace before it has a venture.
        $prototype = PrototypeEvidence::where(fn ($q) => $q->whereIn('venture_id', $ventureIds)->orWhere('team_id', $m->team_id))
            ->where('level', '>=', 3)->latest('level')->latest('id')->first();
        // S54 Minutes 28 Dec: the Venture Builder certificate means the mentor approved the prototype and it is ready for the
        // market. Registering the company comes after it, with a service provider, so it is no longer a condition here.
        $prototypeSigned = RecordSignature::where('mentorship_id', $m->id)->where('item', 'confirm:prototype')->count() >= 2;

        return [
            ['key' => 'confirm:prototype', 'title' => 'Prototype complete',
                'statement' => $prototype === null ? 'No working prototype recorded yet.'
                    : $m->team->name.' has a working prototype: '.$prototype->label().', tested with '.$prototype->users_tested.' people. '.$prototype->summary.($prototype->media_url ? ' Photo or video: '.$prototype->media_url : ''),
                'ready' => $prototype !== null, 'why' => $prototype === null ? 'Waiting for the team to add its working prototype here on the Record tab.' : null,
                'needsPrototype' => $prototype === null],
            ['key' => 'confirm:venture', 'title' => 'Moved to Venture Builder',
                'statement' => $m->team->name.'\'s prototype is approved by the mentor and ready to take to market. The team can now register the company with a service provider, list its pitch for investors and show its idea to idea buyers.',
                'ready' => $prototypeSigned, 'why' => $prototypeSigned ? null : 'Both sides sign "Prototype complete" first.', 'needsPrototype' => false],
        ];
    }

    /** After a click-to-sign: once both sides have confirmed a journey step, everyone gets the certificate. */
    public static function afterSignature(Mentorship $m, string $key): void
    {
        $type = ['confirm:prototype' => 'prototype_complete', 'confirm:venture' => 'venture_builder'][$key] ?? null;
        if ($type === null || RecordSignature::where('mentorship_id', $m->id)->where('item', $key)->count() < 2) {
            return;
        }
        $title = ($type === 'prototype_complete' ? 'Prototype completed: ' : 'Moved to Venture Builder: ').$m->team->name;
        foreach (self::people($m) as $person) {
            self::once($person, $type, $title, $m, $m->team->name);
        }
    }

    /**
     * Every certificate of this mentorship's journey, for the Record tab: who holds it, the code to check it.
     *
     * @return list<array{type: string, label: string, title: string, holder: string, code: string, issuedAt: string}>
     */
    public static function forMentorship(Mentorship $m, ?User $viewer = null): array
    {
        $people = self::people($m)->pluck('id');
        $subjects = [[MentorshipRequest::class, MentorshipRequest::where('team_id', $m->team_id)->where('mentor_id', $m->mentor_id)->pluck('id')],
            [PlanMilestone::class, PlanMilestone::where('team_id', $m->team_id)->pluck('id')], [Mentorship::class, collect([$m->id])]];
        $out = [];
        foreach ($subjects as [$class, $ids]) {
            foreach (Achievement::with('user:id,name')->where('subject_type', (new $class)->getMorphClass())->whereIn('subject_id', $ids)->whereIn('user_id', $people)
                ->whereNull('revoked_at')->orderBy('issued_at')->get() as $a) {
                $out[] = ['type' => $a->type, 'label' => Achievement::TYPES[$a->type] ?? 'Certificate', 'title' => $a->title, 'holder' => $a->user->name,
                    'code' => $a->code, 'issuedAt' => $a->issued_at->format('j M Y'), 'holderId' => $a->user_id];
            }
        }
        // The mentor's onboarding certificate and everyone's profile certificate, for the full picture.
        foreach (Achievement::with('user:id,name')->where('type', 'profile_complete')->whereIn('user_id', $people)->get() as $a) {
            $out[] = ['type' => $a->type, 'label' => Achievement::TYPES[$a->type], 'title' => $a->title, 'holder' => $a->user->name, 'code' => $a->code,
                'issuedAt' => $a->issued_at->format('j M Y'), 'holderId' => $a->user_id];
        }
        $onboarding = Certificate::with('course:id,title,slug')->where('user_id', $m->mentor_id)->whereHas('course', fn ($q) => $q->where('slug', 'mentor-onboarding'))->first();
        if ($onboarding !== null) {
            $out[] = ['type' => 'mentor_onboarding', 'label' => 'Mentor onboarding completed', 'title' => $onboarding->course->title, 'holder' => $m->mentor->name,
                'code' => $onboarding->code, 'issuedAt' => $onboarding->issued_at->format('j M Y'), 'holderId' => $m->mentor_id];
        }

        // Issues 24 Dec: each person sees their own certificates first, marked as theirs, so a learner never opens the mentor's by mistake.
        $out = array_map(function (array $c) use ($viewer): array {
            $c['mine'] = $viewer !== null && $c['holderId'] === $viewer->id;
            unset($c['holderId']);

            return $c;
        }, $out);
        usort($out, fn (array $a, array $b): int => (int) $b['mine'] <=> (int) $a['mine']);

        return $out;
    }

    /** @return Collection<int, User> */
    private static function people(Mentorship $m): Collection
    {
        return $m->team->members()->get()->push($m->mentor)->unique('id')->values();
    }

    private static function once(User $user, string $type, string $title, Model $subject, ?string $subjectName): void
    {
        $exists = Achievement::where('user_id', $user->id)->where('type', $type)->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->exists();
        if (! $exists) {
            Achievements::issue($user, $type, $title, self::ISSUER, $subject, $subjectName);
        }
    }
}
