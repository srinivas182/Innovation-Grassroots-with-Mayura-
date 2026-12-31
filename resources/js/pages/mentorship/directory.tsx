import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, MapPin, Users } from 'lucide-react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { EmptyState } from '@/components/ui/empty-state';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';

type Option = { value: string; label: string };
interface Mentor {
    userId: number;
    id: number;
    name: string;
    headline: string | null;
    bio: string | null;
    sectors: string[];
    languages: string[];
    expertise: string[];
    province: string | null;
    capacity: number;
    days: string[];
    accepting: boolean;
    match: { score: number; reasons: string[] } | null;
    offer: { kind: string; summary: string } | null;
}
interface Props {
    mentors: Mentor[];
    filters: { sector: string; province: string; language: string; team: string };
    team: { slug: string; name: string; mentorUserId: number | null; appliedTo: number[] } | null;
    myTeams: { slug: string; name: string }[];
    sectors: string[];
    languages: string[];
    provinces: Option[];
}

const pretty = (s: string) => label(s);
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

export default function MentorDirectory({ mentors, filters, team, myTeams, sectors, languages, provinces }: Props) {
    // S19.2 pick up to three mentors to compare their offers side by side.
    const [picked, setPicked] = useState<number[]>([]);
    const pick = (id: number) => setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : p.length >= 3 ? p : [...p, id]));
    const apply = (next: Partial<Props['filters']>) =>
        router.get('/mentors', Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v !== '')), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    return (
        <AppLayout breadcrumbs={[{ title: 'Mentors', href: '/mentors' }]}>
            <Head title="Mentors" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader title="Vetted mentors" description="Every mentor here is identity-checked, background-checked, referenced and trained." />
                {myTeams.length === 0 && (
                    <p className="text-muted-foreground text-sm">
                        Each mentor gets a match score out of 100 for your team once you are in one.{' '}
                        <Link href="/teams" className="text-primary underline">
                            Find or start a team
                        </Link>
                    </p>
                )}
                {myTeams.length > 0 && (
                    <div className="grid gap-1.5 md:max-w-xs">
                        <Label htmlFor="team">Match mentors to my team</Label>
                        <select id="team" className={selectClass} value={filters.team} onChange={(e) => apply({ team: e.target.value })}>
                            <option value="none">No team (hide match scores)</option>
                            {myTeams.map((t) => (
                                <option key={t.slug} value={t.slug}>
                                    {t.name}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
                <div className="grid gap-3 sm:grid-cols-3 md:max-w-3xl">
                    {[
                        ['sector', 'Sector', sectors.map((s) => ({ value: s, label: pretty(s) }))],
                        ['province', 'Province', provinces],
                        ['language', 'Language', languages.map((l) => ({ value: l, label: l }))],
                    ].map(([key, label, options]) => (
                        <div key={key as string} className="grid gap-1.5">
                            <Label htmlFor={key as string}>{label as string}</Label>
                            <select
                                id={key as string}
                                className={selectClass}
                                value={filters[key as keyof Props['filters']]}
                                onChange={(e) => apply({ [key as string]: e.target.value })}
                            >
                                <option value="">Any</option>
                                {(options as Option[]).map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    ))}
                </div>
                {mentors.length === 0 ? (
                    <EmptyState icon={Users} title="No mentors match yet" description="New mentors join as they finish vetting. Try fewer filters." />
                ) : (
                    <>
                        {picked.length > 0 && (
                            <div className="bg-primary/5 flex flex-wrap items-center gap-3 rounded-xl border p-3 text-sm">
                                <span>{picked.length} of 3 chosen to compare</span>
                                <Button asChild size="sm">
                                    <Link href={route('mentorship.compare', { mentors: picked })}>Compare offers</Link>
                                </Button>
                            </div>
                        )}
                        <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {mentors.map((m) => (
                                <li key={m.id} className="bg-card flex flex-col gap-3 rounded-xl border p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <h2 className="font-semibold">{m.name}</h2>
                                            {m.headline && <p className="text-muted-foreground text-sm">{m.headline}</p>}
                                        </div>
                                        <div className="flex flex-col items-end gap-1">
                                            <Badge variant={m.accepting ? 'success' : 'neutral'}>{m.accepting ? 'Accepting' : 'Full'}</Badge>
                                            {m.match && (
                                                <Badge variant="info" className="whitespace-nowrap">
                                                    Match {m.match.score}%
                                                </Badge>
                                            )}
                                        </div>
                                    </div>
                                    {m.match && m.match.reasons.length > 0 && <p className="text-primary text-xs">{m.match.reasons.join(' · ')}</p>}
                                    {m.offer && (
                                        <p className="bg-surface rounded-md p-2 text-xs">
                                            <span className="font-medium">{m.offer.kind === 'builder' ? 'Builder · ' : 'Adviser · '}</span>
                                            {m.offer.summary}
                                        </p>
                                    )}
                                    {m.bio && <p className="line-clamp-3 text-sm">{m.bio}</p>}
                                    <div className="flex flex-wrap gap-1.5">
                                        {m.sectors.map((s) => (
                                            <Badge key={s} variant="neutral">
                                                {pretty(s)}
                                            </Badge>
                                        ))}
                                    </div>
                                    <div className="text-muted-foreground mt-auto flex flex-wrap gap-x-4 gap-y-1 text-xs">
                                        {m.province && (
                                            <span className="inline-flex items-center gap-1">
                                                <MapPin className="size-3.5" aria-hidden /> {label(m.province)}
                                            </span>
                                        )}
                                        <span>{m.languages.join(', ')}</span>
                                        <span className="inline-flex items-center gap-1">
                                            <CalendarDays className="size-3.5" aria-hidden /> {m.days.length} {m.days.length === 1 ? 'day' : 'days'} a
                                            week
                                        </span>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button asChild size="sm" variant="outline">
                                            <Link href={`/mentors/${m.id}`}>Portfolio</Link>
                                        </Button>
                                        <label className="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-md px-2 text-xs">
                                            <Checkbox
                                                checked={picked.includes(m.id)}
                                                onCheckedChange={() => pick(m.id)}
                                                aria-label={`Compare ${m.name}`}
                                            />
                                            Compare
                                        </label>
                                        {team &&
                                            (team.mentorUserId === m.userId ? (
                                                <span className="rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                                                    Your mentor
                                                </span>
                                            ) : team.mentorUserId !== null ? (
                                                <span className="text-muted-foreground text-xs">{team.name} already has a mentor</span>
                                            ) : team.appliedTo.includes(m.userId) ? (
                                                <span className="text-muted-foreground text-xs">Applied: waiting for a reply</span>
                                            ) : (
                                                <Button asChild size="sm">
                                                    <Link href={`/teams/${team.slug}/apply/${m.id}`}>Apply</Link>
                                                </Button>
                                            ))}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
