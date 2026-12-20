import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';

interface Health {
    id: number;
    cohort: string;
    organisation: string;
    invited: number;
    joined: number;
    joinedPercent: number;
    active7: number;
    teams: number;
    goals: number;
    sessions: number;
    sessions7: number;
    checkins: number;
    nps: number | null;
    open: number;
    onboarded: boolean;
    comments: { day: number; score: number | null; hard: string | null; wish: string | null }[];
}

/** S11.2 Pilot cohort health, sent to staff and the partner every Monday. */
export default function AdminPilot({
    pilots,
    cohorts,
    checkins,
}: {
    pilots: Health[];
    cohorts: { id: number; name: string; organisation: string; pilot: boolean; participants: number }[];
    checkins: { sent: number; answered: number; nps: number | null };
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Pilot cohort', href: '/admin/pilot' }]}>
            <Head title="Pilot cohort" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Launch"
                    title="Pilot cohort"
                    description="Onboarding is complete when 90% of invited participants have joined. This report goes to staff and the partner every Monday."
                    actions={
                        <Button asChild variant="outline">
                            <a href={route('ecosystem.admin.pilot.export')}>Export to Excel</a>
                        </Button>
                    }
                />
                <section className="grid gap-3 sm:grid-cols-3">
                    <StatTile label="Check-ins sent (everyone)" value={String(checkins.sent)} />
                    <StatTile label="Check-ins answered" value={String(checkins.answered)} />
                    <StatTile label="Check-in score (−100 to 100)" value={String(checkins.nps ?? '–')} />
                </section>
                {pilots.length === 0 && <p className="text-muted-foreground text-sm">No cohort is marked as the pilot yet. Mark one below.</p>}
                {pilots.map((h) => (
                    <section key={h.id} className="space-y-3 rounded-xl border p-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 className="flex-1 text-lg font-semibold">
                                {h.cohort} <span className="text-muted-foreground text-sm font-normal">{h.organisation}</span>
                            </h2>
                            <Badge variant={h.onboarded ? 'success' : 'warning'}>
                                {h.onboarded ? 'Onboarding complete' : 'Onboarding in progress'}
                            </Badge>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-4">
                            <StatTile label="Joined" value={`${h.joined} of ${h.invited} (${h.joinedPercent}%)`} />
                            <StatTile label="Active this week" value={String(h.active7)} />
                            <StatTile label="Goals set" value={String(h.goals)} />
                            <StatTile label="Sessions (this week)" value={`${h.sessions} (${h.sessions7})`} />
                            <StatTile label="Teams" value={String(h.teams)} />
                            <StatTile label="Check-ins answered" value={String(h.checkins)} />
                            <StatTile label="Check-in score" value={String(h.nps ?? '–')} />
                            <StatTile label="Open problems" value={String(h.open)} />
                        </div>
                        {h.comments.length > 0 && (
                            <ul className="divide-y rounded-lg border text-sm">
                                {h.comments.map((c, i) => (
                                    <li key={i} className="p-2">
                                        <span className="text-muted-foreground text-xs">
                                            Day {c.day}
                                            {c.score !== null && <> · score {c.score}</>}
                                        </span>
                                        {c.hard && <p>Hard: {c.hard}</p>}
                                        {c.wish && <p>Add: {c.wish}</p>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                ))}
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Cohorts</h2>
                    <ul className="divide-y rounded-xl border text-sm">
                        {cohorts.map((c) => (
                            <li key={c.id} className="flex flex-wrap items-center gap-2 p-3">
                                <span className="flex-1">
                                    <strong>{c.name}</strong> · {c.organisation} · {plural(c.participants, 'participant')}
                                </span>
                                <Button
                                    size="sm"
                                    variant={c.pilot ? 'outline' : 'default'}
                                    onClick={() =>
                                        router.put(route('ecosystem.admin.pilot.toggle', c.id), { pilot: !c.pilot }, { preserveScroll: true })
                                    }
                                >
                                    {c.pilot ? 'Remove pilot mark' : 'Mark as pilot'}
                                </Button>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
