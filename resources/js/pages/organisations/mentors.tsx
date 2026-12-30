import { Head, router, useForm } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Row {
    membershipId: number;
    mentorId?: number;
    name: string;
    email: string;
    status: 'invited' | 'active';
    joined: string | null;
    activeTeams?: number;
    capacity?: number;
    sessions30?: number;
    hours?: number;
    lastSession?: string | null;
    replyHours?: number | null;
    rating?: number | null;
    ratings?: number;
    prototypes?: number;
    pilots?: number;
    funded?: number;
    alerts?: string[];
}

interface JoinRequest {
    id: number;
    name: string;
    kind: 'mentor' | 'student';
    asked: string;
    mentorStatus: string | null;
}

interface Props {
    organisation: { slug: string; name: string; code: string | null };
    mentors: Row[];
    quietDays: number;
    joinRequests?: JoinRequest[];
    finalists?: Finalist[];
}

/** S19.3 The organisation's own mentor community: load, activity, ratings and what their teams achieved. */
export default function OrganisationMentors({ organisation, mentors, quietDays, joinRequests = [], finalists = [] }: Props) {
    const decide = (r: JoinRequest, approve: boolean) =>
        router.post(route('mentorship.organisation.join-requests.decide', [organisation.slug, r.id]), { approve }, { preserveScroll: true });
    const invite = useForm({ email: '' });
    const send: FormEventHandler = (e) => {
        e.preventDefault();
        invite.post(route('mentorship.organisation.mentors.invite', organisation.slug), { preserveScroll: true, onSuccess: () => invite.reset() });
    };
    const active = mentors.filter((m) => m.status === 'active');
    const flagged = active.filter((m) => (m.alerts ?? []).length > 0);

    return (
        <AppLayout
            breadcrumbs={[
                { title: organisation.name, href: `/organisations/${organisation.slug}` },
                { title: 'Mentors', href: '#' },
            ]}
        >
            <Head title={`Mentors · ${organisation.name}`} />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Your mentors"
                    description={`How each mentor in your community is doing. Alerts show mentors over capacity or without a session in ${quietDays} days; you also get them by notification every Monday.`}
                />
                {/* S61 Challenge finalists who still need a mentor. */}
                <section
                    aria-labelledby="finalists-h"
                    className="space-y-2 rounded-xl border-2 border-[#2F80ED]/40 bg-[#EAF2FE] p-4 dark:bg-sky-950/30"
                >
                    <h2 id="finalists-h" className="font-semibold">
                        Challenge finalists who need a mentor
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        Winning and shortlisted teams from announced challenges. Match each with one of your mentors who has room.
                    </p>
                    {finalists.length === 0 ? (
                        <p className="text-sm">No finalists waiting right now.</p>
                    ) : (
                        <ul className="space-y-2">
                            {finalists.map((f) => (
                                <FinalistRow key={f.id} f={f} slug={organisation.slug} mentors={active} />
                            ))}
                        </ul>
                    )}
                </section>
                {/* S25 Part B People who chose this organisation when they signed up. */}
                <section aria-labelledby="join-h" className="space-y-2">
                    <h2 id="join-h" className="font-semibold">
                        Join requests
                    </h2>
                    {joinRequests.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            Nobody is waiting. Mentors and students who choose {organisation.name} when they sign up appear here for you to approve.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {joinRequests.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium">{r.name}</p>
                                        <p className="text-muted-foreground text-xs">
                                            {r.kind === 'mentor' ? 'Mentor' : 'Student or innovator'} · asked {r.asked}
                                            {r.mentorStatus ? ` · ${r.mentorStatus}` : ''}
                                        </p>
                                    </div>
                                    <Button size="sm" onClick={() => decide(r, true)}>
                                        Approve
                                    </Button>
                                    <Button size="sm" variant="outline" onClick={() => decide(r, false)}>
                                        Decline
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <div className="grid items-start gap-4 md:grid-cols-2">
                    <form onSubmit={send} className="bg-card space-y-2 rounded-xl border p-4">
                        <Label htmlFor="invite-email">Invite a mentor by email</Label>
                        <div className="flex gap-2">
                            <Input
                                id="invite-email"
                                type="email"
                                value={invite.data.email}
                                onChange={(e) => invite.setData('email', e.target.value)}
                            />
                            <Button type="submit" disabled={invite.processing}>
                                Invite
                            </Button>
                        </div>
                        <InputError message={invite.errors.email} />
                    </form>
                    <div className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <p className="font-medium">Mentor code</p>
                        {organisation.code ? (
                            <p>
                                Mentors enter <span className="bg-surface rounded px-2 py-1 font-mono text-base">{organisation.code}</span> under
                                Mentor → Organisations to join.
                            </p>
                        ) : (
                            <p className="text-muted-foreground">Create a code to share at events and in your newsletter.</p>
                        )}
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.post(route('mentorship.organisation.mentors.code', organisation.slug), {}, { preserveScroll: true })
                            }
                        >
                            {organisation.code ? 'Make a new code' : 'Create a code'}
                        </Button>
                    </div>
                </div>
                {flagged.length > 0 && (
                    <div
                        className="flex items-start gap-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300"
                        role="status"
                    >
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        {flagged.length} {flagged.length === 1 ? 'mentor needs' : 'mentors need'} attention.
                    </div>
                )}
                <div tabIndex={0} role="region" aria-label="Mentors" className="overflow-x-auto rounded-xl border">
                    <table className="w-full min-w-[900px] text-sm">
                        <thead className="bg-surface text-left text-xs">
                            <tr>
                                <th className="p-2">Mentor</th>
                                <th className="p-2">Teams / capacity</th>
                                <th className="p-2">Sessions (30 days)</th>
                                <th className="p-2">Hours in total</th>
                                <th className="p-2">Replies within</th>
                                <th className="p-2">Team rating</th>
                                <th className="p-2">Prototypes · pilots · funded</th>
                                <th className="p-2" />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {mentors.length === 0 && (
                                <tr>
                                    <td colSpan={8} className="text-muted-foreground p-4">
                                        No mentors yet. Invite one or share your code.
                                    </td>
                                </tr>
                            )}
                            {mentors.map((m) => (
                                <tr key={m.membershipId} className={(m.alerts ?? []).length > 0 ? 'bg-amber-50/60 dark:bg-amber-950/40' : undefined}>
                                    <td className="p-2">
                                        {m.status === 'active' && m.mentorId ? (
                                            <a href={`/mentors/${m.mentorId}/contribution`} className="font-medium hover:underline">
                                                {m.name}
                                            </a>
                                        ) : (
                                            <p className="font-medium">{m.name}</p>
                                        )}
                                        {m.status === 'invited' ? (
                                            <Badge variant="neutral">Invited</Badge>
                                        ) : (
                                            (m.alerts ?? []).map((a) => (
                                                <span key={a} className="block text-xs text-amber-800 dark:text-amber-300">
                                                    {a}
                                                </span>
                                            ))
                                        )}
                                    </td>
                                    {m.status === 'active' ? (
                                        <>
                                            <td className="p-2">
                                                {m.activeTeams} / {m.capacity}
                                            </td>
                                            <td className="p-2">
                                                {m.sessions30}
                                                {m.lastSession && <span className="text-muted-foreground block text-xs">last {m.lastSession}</span>}
                                            </td>
                                            <td className="p-2">{m.hours}</td>
                                            <td className="p-2">
                                                {m.replyHours === null ? '–' : `${m.replyHours} ${m.replyHours === 1 ? 'hour' : 'hours'}`}
                                            </td>
                                            <td className="p-2">{m.rating === null ? '–' : `${m.rating} / 5 (${m.ratings})`}</td>
                                            <td className="p-2">
                                                {m.prototypes} · {m.pilots} · {m.funded}
                                            </td>
                                        </>
                                    ) : (
                                        <td colSpan={6} className="text-muted-foreground p-2">
                                            Waiting for them to accept.
                                        </td>
                                    )}
                                    <td className="p-2 text-right">
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.delete(route('mentorship.organisation.mentors.remove', [organisation.slug, m.membershipId]), {
                                                    preserveScroll: true,
                                                })
                                            }
                                        >
                                            Remove
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <p className="text-muted-foreground text-xs">
                    Prototypes count teams with a working prototype (level 3 or more). Ratings are from the mentors&apos; teams, once a month, shown
                    as an average.
                </p>
            </div>
        </AppLayout>
    );
}

interface Finalist {
    id: number;
    team: string;
    teamSlug: string;
    title: string;
    summary: string;
    status: 'winner' | 'shortlisted';
    challenge: string;
    host: string;
}

function FinalistRow({ f, slug, mentors }: { f: Finalist; slug: string; mentors: Row[] }) {
    const form = useForm({ mentor_id: '' });
    const withRoom = mentors.filter((m) => m.mentorId && (m.capacity === undefined || (m.activeTeams ?? 0) < m.capacity));
    return (
        <li className="space-y-2 rounded-lg bg-white p-3 text-sm dark:bg-slate-900">
            <div className="flex flex-wrap items-baseline gap-2">
                <strong className="flex-1">{f.team}</strong>
                <Badge variant={f.status === 'winner' ? 'success' : 'info'}>{f.status === 'winner' ? 'Winner' : 'Shortlisted'}</Badge>
            </div>
            <p className="text-muted-foreground text-xs">
                {f.challenge} · {f.host}
            </p>
            <p>
                <span className="font-medium">{f.title}.</span> {f.summary}
            </p>
            <form
                className="flex flex-wrap items-start gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(route('mentorship.organisations.finalists.match', [slug, f.id]), { preserveScroll: true });
                }}
            >
                <select
                    aria-label={`Mentor for ${f.team}`}
                    className="border-input bg-background h-10 min-w-48 flex-1 rounded-md border px-3 text-sm"
                    value={form.data.mentor_id}
                    onChange={(e) => form.setData('mentor_id', e.target.value)}
                >
                    <option value="">Choose a mentor with room</option>
                    {withRoom.map((m) => (
                        <option key={m.mentorId} value={m.mentorId}>
                            {m.name} ({m.activeTeams ?? 0}/{m.capacity ?? '?'} teams)
                        </option>
                    ))}
                </select>
                <Button type="submit" size="sm" disabled={form.processing}>
                    Match
                </Button>
                <InputError message={form.errors.mentor_id} />
            </form>
        </li>
    );
}
