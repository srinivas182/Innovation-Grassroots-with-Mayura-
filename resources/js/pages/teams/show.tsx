import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Copy, Crown, MessageSquare, Share2 } from 'lucide-react';
import { useState } from 'react';

import { TeamGoals, type TeamGoal } from '@/components/goals/team-goals';
import InputError from '@/components/input-error';
import { TeamFields, type TeamForm, type TeamOptions } from '@/components/teams/team-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { WorkspaceShell, type WorkspaceFrame } from '@/components/workspace/workspace-shell';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface RequestRow {
    id: number;
    mentor: string;
    status: string;
    submittedAt: string;
    expiresAt: string;
    question: string | null;
    answer: string | null;
    declineReason: string | null;
    declineNote: string | null;
    waitlistPosition: number | null;
}
interface Props {
    team: TeamForm & {
        slug: string;
        inviteCode: string | null;
        inviteLink: string | null;
        isLead: boolean;
        isMember: boolean;
        languages: string[] | null;
    };
    members: { id: number; name: string; role: string }[];
    mentor: { id: number; name: string; since: string } | null;
    requests: RequestRow[];
    openCount: number;
    maxOpen: number;
    options: TeamOptions;
    goals: TeamGoal[];
    metrics: string[];
    canEditGoals: boolean;
    templates: [string, string, number][];
    maxGoals: number;
    hasWorkspace: boolean;
    /** S41b Shown as the workspace's Team tab once a mentor has accepted. */
    workspace: WorkspaceFrame | null;
}

const STATUS: Record<string, ['success' | 'warning' | 'danger' | 'info' | 'neutral', string]> = {
    open: ['info', 'Waiting for reply'],
    question: ['warning', 'Mentor asked a question'],
    waitlisted: ['warning', 'Waitlisted'],
    accepted: ['success', 'Accepted'],
    declined: ['danger', 'Declined'],
    withdrawn: ['neutral', 'Withdrawn'],
    lapsed: ['neutral', 'No reply in time'],
};

function Answer({ id }: { id: number }) {
    const form = useForm({ answer: '' });
    return (
        <form
            className="mt-2 space-y-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('mentorship.requests.answer', id), { preserveScroll: true });
            }}
        >
            <Textarea rows={2} aria-label="Your answer" value={form.data.answer} onChange={(e) => form.setData('answer', e.target.value)} />
            <InputError message={form.errors.answer} />
            <Button size="sm" type="submit" disabled={!form.data.answer}>
                Send answer
            </Button>
        </form>
    );
}

export default function TeamPage({
    team,
    members,
    mentor,
    requests,
    openCount,
    maxOpen,
    options,
    goals,
    metrics,
    canEditGoals,
    templates,
    maxGoals,
    hasWorkspace,
    workspace,
}: Props) {
    const { auth, errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState(false);
    const form = useForm<TeamForm>({
        name: team.name,
        description: team.description ?? '',
        sector: team.sector ?? '',
        province: team.province ?? '',
        stage: team.stage ?? '',
        languages: team.languages ?? [],
    });
    const opts = { preserveScroll: true };
    const share = team.inviteLink
        ? `https://wa.me/?text=${encodeURIComponent(`Join our team "${team.name}" on Grassroots Enterprise. Code ${team.inviteCode}: ${team.inviteLink}`)}`
        : null;

    const body = (
        <>
            {flash?.status === 'workspace-needs-mentor' && (
                <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                    The workspace opens once a mentor accepts your team.
                </p>
            )}
            {flash?.status === 'applied' && (
                <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                    Application sent. Mentors reply within 7 days.
                </p>
            )}
            {editing && (
                <form
                    className="bg-card space-y-4 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.patch(route('mentorship.teams.update', team.slug), { ...opts, onSuccess: () => setEditing(false) });
                    }}
                >
                    <TeamFields data={form.data} set={(k, v) => form.setData(k, v)} errors={form.errors} options={options} />
                    <Button type="submit">Save</Button>
                </form>
            )}
            <section className="bg-card space-y-3 rounded-xl border p-4">
                <h2 className="font-semibold">Mentor</h2>
                {mentor ? (
                    <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span>
                            <span className="font-medium">{mentor.name}</span> since {mentor.since}
                        </span>
                        <Button asChild size="sm">
                            <Link href={`/messages?to=${mentor.id}`}>
                                <MessageSquare className="size-4" /> Message
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span className="text-muted-foreground">
                            No mentor yet. {openCount}/{maxOpen} open applications.
                        </span>
                        {team.isLead && (
                            <Button asChild size="sm">
                                <Link href={`/mentors?team=${team.slug}`}>Find a mentor</Link>
                            </Button>
                        )}
                    </div>
                )}
            </section>
            <TeamGoals teamSlug={team.slug} goals={goals} metrics={metrics} canEdit={canEditGoals} templates={templates} maxGoals={maxGoals} />
            {requests.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">Applications</h2>
                    <ul className="divide-y rounded-xl border">
                        {requests.map((r) => {
                            const [variant, label] = STATUS[r.status] ?? ['neutral', r.status];
                            return (
                                <li key={r.id} className="space-y-1 p-4 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="flex-1 font-medium">{r.mentor}</span>
                                        <Badge variant={variant}>
                                            {label}
                                            {r.waitlistPosition ? ` · place ${r.waitlistPosition}` : ''}
                                        </Badge>
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        Sent {r.submittedAt}
                                        {['open', 'question'].includes(r.status) && ` · reply due by ${r.expiresAt}`}
                                    </p>
                                    {r.declineReason && (
                                        <p className="rounded-md bg-red-50 p-2 text-red-950 dark:bg-red-950/40 dark:text-red-300">
                                            {r.declineReason}
                                            {r.declineNote && `: ${r.declineNote}`}
                                        </p>
                                    )}
                                    {r.question && (
                                        <p className="rounded-md bg-amber-50 p-2 text-amber-950 dark:bg-amber-950/40 dark:text-amber-300">
                                            Question: {r.question}
                                            {r.answer && <span className="block">Your answer: {r.answer}</span>}
                                        </p>
                                    )}
                                    {r.status === 'question' && team.isMember && <Answer id={r.id} />}
                                    {team.isLead && ['open', 'question', 'waitlisted'].includes(r.status) && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => router.post(route('mentorship.requests.withdraw', r.id), {}, opts)}
                                        >
                                            Withdraw
                                        </Button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </section>
            )}
            <section className="space-y-2">
                <h2 className="font-semibold">Members</h2>
                <ul className="divide-y rounded-xl border">
                    {members.map((m) => (
                        <li key={m.id} className="flex items-center gap-2 p-3 text-sm">
                            <span className="flex-1">{m.name}</span>
                            {m.role === 'lead' && <Crown className="text-amber size-4" aria-label="Lead" />}
                            {team.isLead && m.id !== auth.user.id && m.role !== 'lead' && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.patch(route('mentorship.teams.members.lead', [team.slug, m.id]), {}, opts)}
                                >
                                    Make lead
                                </Button>
                            )}
                            {(team.isLead || m.id === auth.user.id) && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.delete(route('mentorship.teams.members.remove', [team.slug, m.id]), opts)}
                                >
                                    {m.id === auth.user.id ? 'Leave' : 'Remove'}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
                <InputError message={errors.member} />
            </section>
            {team.inviteCode && (
                <section className="bg-surface space-y-2 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Invite teammates</h2>
                    <p>
                        Code: <span className="font-mono text-lg font-semibold tracking-widest">{team.inviteCode}</span>
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {share && (
                            <Button asChild size="sm">
                                <a href={share} target="_blank" rel="noopener noreferrer">
                                    <Share2 className="size-4" /> Share on WhatsApp
                                </a>
                            </Button>
                        )}
                        <Button size="sm" variant="outline" onClick={() => team.inviteLink && navigator.clipboard?.writeText(team.inviteLink)}>
                            <Copy className="size-4" /> Copy link
                        </Button>
                    </div>
                </section>
            )}
        </>
    );

    if (workspace) {
        return (
            <WorkspaceShell frame={workspace} title="Team">
                {team.isLead && (
                    <div className="flex justify-end">
                        <Button variant="outline" size="sm" onClick={() => setEditing(!editing)}>
                            {editing ? 'Close' : 'Edit team'}
                        </Button>
                    </div>
                )}
                {body}
            </WorkspaceShell>
        );
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Teams', href: '/teams' },
                { title: team.name, href: `/teams/${team.slug}` },
            ]}
        >
            <Head title={team.name} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title={team.name}
                    description={team.description ?? undefined}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {hasWorkspace && (
                                <Button asChild>
                                    <Link href={`/teams/${team.slug}/workspace`}>Open workspace</Link>
                                </Button>
                            )}
                            {hasWorkspace && (
                                <Button asChild variant="outline">
                                    <Link href={`/teams/${team.slug}/mentor-investment`}>Mentor money</Link>
                                </Button>
                            )}
                            {team.isLead && (
                                <Button variant="outline" onClick={() => setEditing(!editing)}>
                                    {editing ? 'Close' : 'Edit team'}
                                </Button>
                            )}
                        </div>
                    }
                />
                {body}
            </div>
        </AppLayout>
    );
}
