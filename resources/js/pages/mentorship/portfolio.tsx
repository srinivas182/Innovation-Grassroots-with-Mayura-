import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarDays, ExternalLink, MapPin, Trash2 } from 'lucide-react';
import { type ReactNode } from 'react';

import InputError from '@/components/input-error';
import { type Offer, OfferCard } from '@/components/mentorship/offer-card';
import { ReportButton } from '@/components/operations/report-button';
import { pretty } from '@/components/teams/team-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import { Textarea } from '@/components/ui/textarea';
import { VerifiedBadge } from '@/components/verified-badge';
import AppLayout from '@/layouts/app-layout';
import PublicLayout from '@/layouts/public-layout';
import { label } from '@/lib/labels';

interface Props {
    mentor: {
        id: number;
        name: string;
        headline: string | null;
        alumni: boolean;
        homeOrganisation?: string | null;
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
    outcomes: {
        teamsMentored: number;
        activeTeams: number;
        sessions: number;
        pitchesApproved: number;
        venturesListed: number;
        challengeWins: number;
        funded: number;
        investmentRaised: number;
    };
    reported: { id: number; title: string; description: string | null; year: number | null; link: string | null }[];
    isOwn: boolean;
    offer: Offer | null;
    signedIn: boolean;
}

function Shell({ signedIn, mentor, children }: { signedIn: boolean; mentor: Props['mentor']; children: ReactNode }) {
    return signedIn ? (
        <AppLayout
            breadcrumbs={[
                { title: 'Mentors', href: '/mentors' },
                { title: mentor.name, href: `/mentors/${mentor.id}` },
            ]}
        >
            {children}
        </AppLayout>
    ) : (
        <PublicLayout>{children}</PublicLayout>
    );
}

function AddOutcome() {
    const form = useForm({ title: '', description: '', year: '', link: '' });
    return (
        <form
            className="bg-surface grid gap-2 rounded-xl border p-4 sm:grid-cols-[1fr_120px]"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('mentorship.outcomes.store'), { preserveScroll: true, onSuccess: () => form.reset() });
            }}
        >
            <Input
                aria-label="Outcome"
                placeholder="e.g. Helped a team win the SAB Foundation award"
                value={form.data.title}
                onChange={(e) => form.setData('title', e.target.value)}
            />
            <Input aria-label="Year" type="number" placeholder="Year" value={form.data.year} onChange={(e) => form.setData('year', e.target.value)} />
            <Textarea
                aria-label="Details"
                className="sm:col-span-2"
                rows={2}
                placeholder="Details (optional)"
                value={form.data.description}
                onChange={(e) => form.setData('description', e.target.value)}
            />
            <Input
                aria-label="Link"
                className="sm:col-span-2"
                type="url"
                placeholder="Link to proof (optional)"
                value={form.data.link}
                onChange={(e) => form.setData('link', e.target.value)}
            />
            <InputError className="sm:col-span-2" message={form.errors.title ?? form.errors.link ?? form.errors.year} />
            <Button type="submit" className="sm:col-span-2" disabled={!form.data.title}>
                Add a result you achieved
            </Button>
        </form>
    );
}

export default function Portfolio({ mentor, outcomes, reported, isOwn, signedIn, offer }: Props) {
    return (
        <Shell signedIn={signedIn} mentor={mentor}>
            <Head title={mentor.name} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Vetted mentor"
                    title={mentor.name}
                    description={mentor.headline ?? undefined}
                    actions={
                        <div className="flex gap-2">
                            <VerifiedBadge />
                            {mentor.alumni && <Badge variant="success">Alumni founder</Badge>}
                            <Badge variant={mentor.accepting ? 'success' : 'neutral'}>{mentor.accepting ? 'Accepting teams' : 'Full'}</Badge>
                        </div>
                    }
                />
                <section aria-label="Verified results" className="space-y-2">
                    <h2 className="font-semibold">Verified results</h2>
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
                        <StatTile label="Teams mentored" value={String(outcomes.teamsMentored)} hint={`${outcomes.activeTeams} active now`} />
                        <StatTile label="Sessions held" value={String(outcomes.sessions)} />
                        <StatTile label="Pitches approved" value={String(outcomes.pitchesApproved)} />
                        <StatTile label="Ventures listed for investors" value={String(outcomes.venturesListed)} />
                        <StatTile label="Challenge wins" value={String(outcomes.challengeWins)} />
                        <StatTile
                            label="Funded"
                            value={String(outcomes.funded)}
                            hint={`R${new Intl.NumberFormat('en-ZA').format(outcomes.investmentRaised)} raised`}
                        />
                    </div>
                    <p className="text-muted-foreground text-xs">
                        Counted from platform records only: sessions held, pitches the mentor approved, ventures that passed due diligence.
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
                            <MapPin className="size-4" aria-hidden /> {label(mentor.province)}
                        </span>
                    )}
                    <span>{mentor.languages.join(', ')}</span>
                    <span className="inline-flex items-center gap-1">
                        <CalendarDays className="size-4" aria-hidden /> Available {mentor.days.length} days a week
                    </span>
                </p>
                {mentor.homeOrganisation && <p className="text-sm">Mentors with {mentor.homeOrganisation}</p>}
                {offer && <OfferCard offer={offer} />}
                {isOwn && !offer && (
                    <p className="bg-card rounded-xl border p-4 text-sm">
                        Teams can compare mentors before they apply.{' '}
                        <Link href="/mentor/offer" className="text-primary underline">
                            Publish your offer
                        </Link>
                        .
                    </p>
                )}
                {(reported.length > 0 || isOwn) && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Results reported by the mentor</h2>
                        <p className="text-muted-foreground text-xs">
                            These are the mentor's own words and have not been checked by Grassroots Enterprise.
                        </p>
                        <ul className="space-y-2">
                            {reported.map((r) => (
                                <li key={r.id} className="bg-card space-y-1 rounded-xl border p-3 text-sm">
                                    <div className="flex items-start gap-2">
                                        <span className="flex-1 font-medium">
                                            {r.title}
                                            {r.year && <span className="text-muted-foreground font-normal"> · {r.year}</span>}
                                        </span>
                                        {signedIn && !isOwn && <ReportButton type="mentor_outcome" id={r.id} />}
                                        {isOwn && (
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label={`Remove ${r.title}`}
                                                onClick={() => router.delete(route('mentorship.outcomes.destroy', r.id), { preserveScroll: true })}
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        )}
                                    </div>
                                    {r.description && <p>{r.description}</p>}
                                    {r.link && (
                                        <a
                                            href={r.link}
                                            target="_blank"
                                            rel="noopener noreferrer nofollow"
                                            className="inline-flex items-center gap-1 text-xs underline"
                                        >
                                            <ExternalLink className="size-3" /> Source
                                        </a>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {isOwn && <AddOutcome />}
                    </section>
                )}
                {signedIn ? (
                    !isOwn && (
                        <Link href="/teams" className="text-primary text-sm underline">
                            Apply with your team
                        </Link>
                    )
                ) : (
                    <Button asChild>
                        <Link href="/register">Join free to work with a mentor</Link>
                    </Button>
                )}
            </div>
        </Shell>
    );
}
