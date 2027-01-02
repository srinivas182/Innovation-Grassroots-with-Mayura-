import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Copy, Download, Send, Share2 } from 'lucide-react';
import { useState } from 'react';

import { GoalRollup, type Rollup } from '@/components/goals/goal-rollup';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/organisations/licences';
import { pretty } from '@/components/teams/team-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    organisation: { slug: string; name: string };
    cohort: { id: number; name: string; programme: string; startsOn: string | null; endsOn: string | null; inviteLink: string };
    participants: {
        id: number;
        name: string;
        email: string | null;
        mobile: string | null;
        status: string;
        certified: boolean;
        completed: string | null;
        hasAccount: boolean;
    }[];
    teams: { id: number; slug: string; name: string; members: string[]; mentor: string | null }[];
    availableTeams: { id: number; name: string }[];
    mentors: { id: number; name: string; free: number }[];
    goals: { id: number; title: string; metric: string; target: number; current: number; progress: number; dueOn: string | null; teams: number }[];
    metrics: string[];
    teamGoals: Rollup;
    report: Record<'participants' | 'joined' | 'certified' | 'teams' | 'mentored' | 'ventures' | 'jobs', number>;
}
type Errors = Record<string, string>;
const num = (n: number) => new Intl.NumberFormat('en-ZA').format(n);

function AssignMentor({ cohortId, teamId, mentors }: { cohortId: number; teamId: number; mentors: Props['mentors'] }) {
    const [mentor, setMentor] = useState('');
    return (
        <div className="flex flex-wrap gap-2">
            <select aria-label="Mentor" className={`${selectClass} max-w-56`} value={mentor} onChange={(e) => setMentor(e.target.value)}>
                <option value="">Choose a mentor</option>
                {mentors.map((m) => (
                    <option key={m.id} value={m.id}>
                        {m.name} ({m.free} free)
                    </option>
                ))}
            </select>
            <Button
                size="sm"
                variant="outline"
                disabled={!mentor}
                onClick={() =>
                    router.post(route('ecosystem.cohorts.mentors', cohortId), { team_id: teamId, mentor_id: mentor }, { preserveScroll: true })
                }
            >
                Assign
            </Button>
        </div>
    );
}

/** S68 A South African mobile number: 0 + 9 digits starting 6, 7 or 8, or 27 + the same. Empty is fine (email can be used). */
function mobileError(value: string): string | null {
    const digits = value.replace(/\D+/g, '');
    if (digits === '') return null;
    const local = digits.startsWith('27') ? '0' + digits.slice(2) : digits;
    return /^0[6-8]\d{8}$/.test(local)
        ? null
        : 'Enter a South African mobile number: 10 digits starting with 06, 07 or 08 (like 082 123 4567), or +27.';
}

export default function CohortPage({ organisation, cohort, participants, teams, availableTeams, mentors, goals, metrics, teamGoals, report }: Props) {
    const { errors, flash } = usePage<SharedData & { errors: Errors }>().props;
    const opts = { preserveScroll: true };
    const person = useForm({ name: '', mobile: '', email: '' });
    // S68 Mohit 2 Jan: the same check as the server, shown while typing (10 digits from 06/07/08, or +27).
    const mobileProblem = mobileError(person.data.mobile);
    const csv = useForm<{ csv: File | null }>({ csv: null });
    const goal = useForm({ title: '', metric: metrics[0] ?? 'customers', target: '', due_on: '' });
    const [team, setTeam] = useState('');
    const share = `https://wa.me/?text=${encodeURIComponent(`Join ${cohort.programme} (${cohort.name}) on Grassroots Enterprise: ${cohort.inviteLink}`)}`;

    return (
        <AppLayout
            breadcrumbs={[
                { title: organisation.name, href: `/organisations/${organisation.slug}` },
                { title: cohort.name, href: `/cohorts/${cohort.id}` },
            ]}
        >
            <Head title={`${cohort.programme}: ${cohort.name}`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={cohort.programme}
                    title={cohort.name}
                    description={cohort.startsOn ? `${cohort.startsOn}${cohort.endsOn ? ` to ${cohort.endsOn}` : ''}` : undefined}
                    actions={
                        <Button asChild variant="outline">
                            <a href={route('ecosystem.cohorts.export', cohort.id)}>
                                <Download className="size-4" /> Impact report (CSV)
                            </a>
                        </Button>
                    }
                />
                {typeof flash?.status === 'string' && flash.status.length > 20 && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        {flash.status}
                    </p>
                )}

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <StatTile label="Participants" value={String(report.participants)} hint={`${report.joined} joined`} />
                    <StatTile label="Foundation certificates" value={String(report.certified)} />
                    <StatTile label="Teams with a mentor" value={`${report.mentored} / ${report.teams}`} />
                    <StatTile label="Jobs created" value={String(report.jobs)} hint={`${report.ventures} ventures`} />
                </div>

                <section className="bg-surface space-y-2 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Invite link</h2>
                    <p className="text-muted-foreground">Participants open this link, sign up or sign in, and join the cohort.</p>
                    <p className="font-mono text-xs break-all">{cohort.inviteLink}</p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm">
                            <a href={share} target="_blank" rel="noopener noreferrer">
                                <Share2 className="size-4" /> Share on WhatsApp
                            </a>
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => navigator.clipboard?.writeText(cohort.inviteLink)}>
                            <Copy className="size-4" /> Copy link
                        </Button>
                    </div>
                </section>

                <section className="space-y-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="flex-1 font-semibold">Participants</h2>
                        <Button size="sm" variant="outline" onClick={() => router.post(route('ecosystem.cohorts.invites', cohort.id), {}, opts)}>
                            <Send className="size-4" /> Send WhatsApp invitations
                        </Button>
                    </div>
                    <div className="grid gap-3 md:grid-cols-2">
                        <form
                            className="bg-card space-y-2 rounded-xl border p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                person.post(route('ecosystem.cohorts.participants', cohort.id), { ...opts, onSuccess: () => person.reset() });
                            }}
                        >
                            <p className="text-sm font-medium">Add one person</p>
                            <Input
                                aria-label="Name"
                                placeholder="Full name"
                                value={person.data.name}
                                onChange={(e) => person.setData('name', e.target.value)}
                            />
                            <InputError message={person.errors.name} />
                            <Input
                                aria-label="Mobile"
                                type="tel"
                                inputMode="tel"
                                autoComplete="tel"
                                maxLength={16}
                                placeholder="Mobile, e.g. 082 123 4567"
                                value={person.data.mobile}
                                aria-invalid={mobileProblem || person.errors.mobile ? true : undefined}
                                onChange={(e) => person.setData('mobile', e.target.value)}
                            />
                            <InputError message={mobileProblem ?? person.errors.mobile} />
                            <Input
                                aria-label="Email"
                                type="email"
                                placeholder="Email (optional)"
                                value={person.data.email}
                                onChange={(e) => person.setData('email', e.target.value)}
                            />
                            <InputError message={person.errors.email} />
                            <Button size="sm" type="submit" disabled={!person.data.name || mobileProblem !== null}>
                                Add
                            </Button>
                        </form>
                        <form
                            className="bg-card space-y-2 rounded-xl border p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                csv.post(route('ecosystem.cohorts.participants', cohort.id), {
                                    ...opts,
                                    forceFormData: true,
                                    onSuccess: () => csv.reset(),
                                });
                            }}
                        >
                            <p className="text-sm font-medium">Upload a CSV</p>
                            <p className="text-muted-foreground text-xs">Columns: name, mobile, email. Each person needs a mobile number or email.</p>
                            <Input
                                aria-label="CSV file"
                                type="file"
                                accept=".csv,text/csv"
                                onChange={(e) => csv.setData('csv', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={csv.errors.csv ?? errors.csv} />
                            <Button size="sm" type="submit" disabled={!csv.data.csv || csv.processing}>
                                Upload
                            </Button>
                        </form>
                    </div>
                    {participants.length > 0 && (
                        <ul className="divide-y rounded-xl border text-sm">
                            {participants.map((p) => (
                                <li key={p.id} className="flex flex-wrap items-center gap-2 p-3">
                                    <span className="flex-1 font-medium">{p.name}</span>
                                    <span className="text-muted-foreground text-xs">{p.mobile ?? p.email}</span>
                                    {p.certified && <Badge variant="success">Certified</Badge>}
                                    <Badge variant={p.status === 'joined' ? 'info' : 'neutral'}>{p.status === 'joined' ? 'Joined' : 'Invited'}</Badge>
                                    {p.completed ? (
                                        <Badge variant="success">Completed {p.completed}</Badge>
                                    ) : (
                                        p.hasAccount && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.post(
                                                        route('ecosystem.cohorts.complete', cohort.id),
                                                        { participants: [p.id] },
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                Mark completed
                                            </Button>
                                        )
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="font-semibold">Teams and mentors</h2>
                    {teams.length === 0 && (
                        <p className="text-muted-foreground text-sm">Participants create teams on the Teams page. Add their teams here.</p>
                    )}
                    <ul className="divide-y rounded-xl border text-sm">
                        {teams.map((t) => (
                            <li key={t.id} className="space-y-2 p-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link href={`/teams/${t.slug}`} className="flex-1 font-medium hover:underline">
                                        {t.name}
                                    </Link>
                                    {t.mentor ? <Badge variant="success">Mentor: {t.mentor}</Badge> : <Badge variant="warning">No mentor</Badge>}
                                </div>
                                <p className="text-muted-foreground text-xs">{t.members.join(', ')}</p>
                                {!t.mentor && <AssignMentor cohortId={cohort.id} teamId={t.id} mentors={mentors} />}
                            </li>
                        ))}
                    </ul>
                    <InputError message={errors.mentor_id} />
                    {availableTeams.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            <select aria-label="Team" className={`${selectClass} max-w-64`} value={team} onChange={(e) => setTeam(e.target.value)}>
                                <option value="">Add a participant's team</option>
                                {availableTeams.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                            <Button
                                variant="outline"
                                disabled={!team}
                                onClick={() =>
                                    router.post(
                                        route('ecosystem.cohorts.teams', cohort.id),
                                        { team_id: team },
                                        { ...opts, onSuccess: () => setTeam('') },
                                    )
                                }
                            >
                                Add team
                            </Button>
                        </div>
                    )}
                </section>

                <GoalRollup rollup={teamGoals} title="Team goals" linkToWorkspace={false} />
                <section className="space-y-3">
                    <h2 className="font-semibold">Cohort goals</h2>
                    <p className="text-muted-foreground text-sm">Progress adds up the team goals that use the same measure.</p>
                    {goals.map((g) => (
                        <div key={g.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <div className="flex justify-between gap-2">
                                <span className="font-medium">{g.title}</span>
                                <span className="font-semibold">{g.progress}%</span>
                            </div>
                            <ProgressBar value={g.progress} label={g.title} />
                            <p className="text-muted-foreground text-xs">
                                {pretty(g.metric)}: {num(g.current)} of {num(g.target)} from {g.teams} team(s){g.dueOn && ` · due ${g.dueOn}`}
                            </p>
                        </div>
                    ))}
                    <form
                        className="bg-surface grid gap-2 rounded-xl border p-4 sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            goal.post(route('ecosystem.cohorts.goals', cohort.id), { ...opts, onSuccess: () => goal.reset() });
                        }}
                    >
                        <Input
                            className="sm:col-span-2"
                            aria-label="Cohort goal"
                            placeholder="Goal, e.g. 50 jobs created"
                            value={goal.data.title}
                            onChange={(e) => goal.setData('title', e.target.value)}
                        />
                        <select
                            aria-label="Measure"
                            className={selectClass}
                            value={goal.data.metric}
                            onChange={(e) => goal.setData('metric', e.target.value)}
                        >
                            {metrics.map((m) => (
                                <option key={m} value={m}>
                                    {pretty(m)}
                                </option>
                            ))}
                        </select>
                        <Input
                            aria-label="Target"
                            type="number"
                            min={1}
                            placeholder="Target"
                            value={goal.data.target}
                            onChange={(e) => goal.setData('target', e.target.value)}
                        />
                        <DateInput aria-label="Due date" value={goal.data.due_on} onValue={(v) => goal.setData('due_on', v)} />
                        <Button type="submit" disabled={!goal.data.title || !goal.data.target}>
                            Add cohort goal
                        </Button>
                        <InputError message={goal.errors.title ?? goal.errors.target} />
                    </form>
                </section>
            </div>
        </AppLayout>
    );
}
