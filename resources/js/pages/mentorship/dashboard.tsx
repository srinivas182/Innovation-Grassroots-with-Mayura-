import { DashboardBriefing, type Briefing } from '@/components/ai/dashboard-briefing';
import { ToBeShown, type ToBeShownItem } from '@/components/mentorship/to-be-shown';
import { Head, Link } from '@inertiajs/react';
import { Inbox, MessageSquare, Users } from 'lucide-react';

import { GoalRollup, type Rollup } from '@/components/goals/goal-rollup';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';

interface Props {
    toBeShown: ToBeShownItem[];
    briefing: Briefing;
    capacity: number;
    active: number;
    waiting: number;
    waitlisted: number;
    goals: Rollup;
    teams: { slug: string; name: string; since: string; members: string[]; venture: string | null; lastMessageAt: string | null }[];
}

export default function MentorDashboard({ capacity, active, waiting, waitlisted, goals, teams, briefing, toBeShown }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Mentoring', href: '/mentor/dashboard' }]}>
            <Head title="Mentoring" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Mentor"
                    title="Your teams"
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild>
                                <Link href="/mentor/inbox">
                                    <Inbox className="size-4" /> Applications ({waiting})
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href="/mentor/sessions">Sessions</Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href="/mentor/questions">Questions</Link>
                            </Button>
                        </div>
                    }
                />
                {toBeShown.length > 0 && <ToBeShown items={toBeShown} />}
                <DashboardBriefing context="mentor" briefing={briefing} title="Your week: AI briefing" />
                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <StatTile
                        label="Teams"
                        value={`${active} of ${capacity}`}
                        hint={active >= capacity ? 'At capacity' : `${plural(capacity - active, 'place')} free`}
                    />
                    <StatTile label="Waiting for reply" value={String(waiting)} />
                    <StatTile label="Waitlisted" value={String(waitlisted)} />
                    <StatTile label="Capacity" value={String(capacity)} hint="Change in your profile" />
                </div>
                <GoalRollup rollup={goals} title="Your teams' goals" />
                {teams.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title="No teams yet"
                        description="Teams that match your sectors will apply to you. Accept the ones you want to guide."
                    />
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2">
                        {teams.map((t) => (
                            <li key={t.slug} className="bg-card space-y-2 rounded-xl border p-4">
                                <Link href={`/teams/${t.slug}`} className="text-primary font-semibold hover:underline">
                                    {t.name}
                                </Link>
                                <p className="text-muted-foreground text-xs">
                                    Since {t.since} · {t.members.join(', ')}
                                </p>
                                {t.venture && <p className="text-sm">Project: {t.venture}</p>}
                                <p
                                    className={
                                        t.lastMessageAt ? 'text-muted-foreground text-xs' : 'text-xs font-medium text-amber-700 dark:text-amber-300'
                                    }
                                >
                                    {t.lastMessageAt ? `Last message ${t.lastMessageAt}` : 'No messages yet: say hello'}
                                </p>
                                <Button asChild size="sm">
                                    <Link href={`/teams/${t.slug}/workspace`}>Workspace</Link>
                                </Button>
                                <Button asChild size="sm" variant="outline" className="ml-2">
                                    <Link href="/messages">
                                        <MessageSquare className="size-4" /> Messages
                                    </Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
