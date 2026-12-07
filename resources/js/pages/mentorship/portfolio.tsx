import { Head, Link } from '@inertiajs/react';
import { CalendarDays, MapPin } from 'lucide-react';

import { pretty } from '@/components/teams/team-fields';
import { Badge } from '@/components/ui/badge';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import { VerifiedBadge } from '@/components/verified-badge';
import AppLayout from '@/layouts/app-layout';

interface Props {
    mentor: {
        id: number;
        name: string;
        headline: string | null;
        bio: string | null;
        sectors: string[];
        stages: string[];
        languages: string[];
        expertise: string[];
        province: string | null;
        capacity: number;
        accepting: boolean;
        days: string[];
    };
    outcomes: { teamsMentored: number; activeTeams: number; pitchesReady: number; funded: number; investmentRaised: number };
}

export default function Portfolio({ mentor, outcomes }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Mentors', href: '/mentors' },
                { title: mentor.name, href: `/mentors/${mentor.id}` },
            ]}
        >
            <Head title={mentor.name} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title={mentor.name}
                    description={mentor.headline ?? undefined}
                    actions={
                        <div className="flex gap-2">
                            <VerifiedBadge />
                            <Badge variant={mentor.accepting ? 'success' : 'neutral'}>{mentor.accepting ? 'Accepting teams' : 'Full'}</Badge>
                        </div>
                    }
                />
                <section aria-label="Verified outcomes" className="space-y-2">
                    <h2 className="font-semibold">Verified outcomes</h2>
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
                        <StatTile label="Teams mentored" value={String(outcomes.teamsMentored)} />
                        <StatTile label="Active now" value={String(outcomes.activeTeams)} />
                        <StatTile label="Pitches ready" value={String(outcomes.pitchesReady)} />
                        <StatTile label="Funded" value={String(outcomes.funded)} />
                        <StatTile label="Raised" value={`R${new Intl.NumberFormat('en-ZA').format(outcomes.investmentRaised)}`} />
                    </div>
                    <p className="text-muted-foreground text-xs">
                        Counted from real platform records only. Funding is counted once a raise is reported and checked.
                    </p>
                </section>
                {mentor.bio && <p className="whitespace-pre-line">{mentor.bio}</p>}
                <div className="flex flex-wrap gap-1.5">
                    {[...mentor.sectors.map(pretty), ...mentor.stages.map((s) => `${pretty(s)} stage`), ...mentor.expertise].map((t) => (
                        <Badge key={t} variant="neutral">
                            {t}
                        </Badge>
                    ))}
                </div>
                <p className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    {mentor.province && (
                        <span className="inline-flex items-center gap-1">
                            <MapPin className="size-4" aria-hidden /> {mentor.province}
                        </span>
                    )}
                    <span>{mentor.languages.join(', ')}</span>
                    <span className="inline-flex items-center gap-1">
                        <CalendarDays className="size-4" aria-hidden /> Available {mentor.days.length} days a week
                    </span>
                </p>
                <Link href="/teams" className="text-primary text-sm underline">
                    Apply with your team
                </Link>
            </div>
        </AppLayout>
    );
}
