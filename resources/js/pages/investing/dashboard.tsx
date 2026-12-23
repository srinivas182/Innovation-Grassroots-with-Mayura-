import { DashboardBriefing, type Briefing } from '@/components/ai/dashboard-briefing';
import { useMoney } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { type ReactNode } from 'react';

import { AcademyBadge, type Academy } from '@/components/investing/academy-badge';
import { PitchCard, type PitchCardData } from '@/components/investing/pitch-card';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';

interface Props {
    verified: boolean;
    locked: string | null;
    member: boolean;
    counts: { listed: number; watching: number; ndas: number };
    matches: PitchCardData[];
    watchlist: PitchCardData[];
    newest: PitchCardData[];
    recentRooms: { slug: string; name: string; acceptedOn: string }[];
    portfolio: { venture: string; slug: string; amount: number; closedOn: string; verifiedOn: string | null }[];
    portfolioSettings: { public: boolean; amounts: boolean; url: string };
    academy: Academy;
    briefing: Briefing;
}

/** S6-C2 Verified investments, with privacy choices for the public portfolio page. */
function Portfolio({ portfolio, settings }: { portfolio: Props['portfolio']; settings: Props['portfolioSettings'] }) {
    const money = useMoney();
    const save = (data: { portfolio_public: boolean; portfolio_amounts: boolean }) =>
        router.put(route('investing.portfolio.update'), data, { preserveScroll: true });

    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="flex-1 font-semibold">Your portfolio</h2>
                <Link className="text-sm underline" href="/investor/portfolio">
                    Goals, updates and privacy
                </Link>
            </div>
            {portfolio.length === 0 ? (
                <p className="text-muted-foreground text-sm">
                    Investments show here once a round you committed to is closed and checked by our team.
                </p>
            ) : (
                <ul className="divide-y rounded-xl border text-sm">
                    {portfolio.map((h) => (
                        <li key={`${h.slug}-${h.closedOn}`} className="flex flex-wrap items-center gap-3 p-3">
                            <Link className="flex-1 font-medium underline" href={`/investor/portfolio/${h.slug}`}>
                                {h.venture}
                            </Link>
                            <span>{money(h.amount)}</span>
                            <span className="text-muted-foreground text-xs">Verified {h.verifiedOn}</span>
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex flex-wrap gap-4 text-sm">
                <label className="flex items-center gap-2">
                    <Checkbox
                        checked={settings.public}
                        onCheckedChange={(v) => save({ portfolio_public: v === true, portfolio_amounts: settings.amounts })}
                        aria-label="Public portfolio"
                    />
                    Show my portfolio publicly
                </label>
                <label className="flex items-center gap-2">
                    <Checkbox
                        checked={settings.amounts}
                        disabled={!settings.public}
                        onCheckedChange={(v) => save({ portfolio_public: settings.public, portfolio_amounts: v === true })}
                        aria-label="Show amounts"
                    />
                    Show amounts
                </label>
                {settings.public && (
                    <Link className="underline" href={settings.url}>
                        View public page
                    </Link>
                )}
            </div>
        </section>
    );
}

function Section({ title, pitches, empty }: { title: string; pitches: PitchCardData[]; empty: ReactNode }) {
    return (
        <section className="space-y-3">
            <h2 className="font-semibold">{title}</h2>
            {pitches.length === 0 ? (
                <p className="text-muted-foreground text-sm">{empty}</p>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2">
                    {pitches.map((p) => (
                        <PitchCard key={p.slug} pitch={p} />
                    ))}
                </div>
            )}
        </section>
    );
}

/** S5-C1 Investor dashboard. */
export default function InvestorDashboard({
    verified,
    locked,
    member,
    counts,
    matches,
    watchlist,
    newest,
    recentRooms,
    portfolio,
    portfolioSettings,
    academy,
    briefing,
}: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Investing', href: '/investor' }]}>
            <Head title="Investing" />
            <div className="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Investor"
                    title="Your investing dashboard"
                    description="Every venture here was approved by its mentor and passed our due diligence."
                    actions={
                        verified && (
                            <Button asChild>
                                <Link href="/investor/pitches">Browse all pitches</Link>
                            </Button>
                        )
                    }
                />
                <AcademyBadge academy={academy} />
                {portfolio.length > 0 && <DashboardBriefing context="investor" briefing={briefing} title="Your portfolio this week: AI briefing" />}
                {!verified ? (
                    <div className="flex items-start gap-3 rounded-xl border bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        <Lock className="mt-0.5 size-4 shrink-0" />
                        <div className="space-y-1">
                            <p className="font-medium">Pitches open once your identity check is approved.</p>
                            {locked && <p>{locked}</p>}
                        </div>
                    </div>
                ) : (
                    <>
                        {!member && (
                            <div className="flex flex-wrap items-center gap-3 rounded-xl border bg-sky-50 p-4 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">
                                <span className="flex-1">You can read pitches. Data rooms and due-diligence reports are in the member plan.</span>
                                <Button asChild size="sm" variant="outline">
                                    <Link href="/investor/membership">See the member plan</Link>
                                </Button>
                            </div>
                        )}
                        <div className="grid gap-3 sm:grid-cols-3">
                            <StatTile label="Listed ventures" value={String(counts.listed)} />
                            <StatTile label="On your watchlist" value={String(counts.watching)} />
                            <StatTile label="Data rooms opened" value={String(counts.ndas)} hint="NDAs you have signed" />
                        </div>
                        <Section
                            title="Matches your preferences"
                            pitches={matches}
                            empty={
                                <>
                                    No listed venture meets all your preferences yet.{' '}
                                    <Link href="/investor/onboarding" className="text-primary underline">
                                        Change your preferences
                                    </Link>
                                </>
                            }
                        />
                        <Portfolio portfolio={portfolio} settings={portfolioSettings} />
                        <Section title="Your watchlist" pitches={watchlist} empty="Tap the star on a pitch to follow it." />
                        <Section title="Newly listed" pitches={newest} empty="No ventures are listed yet." />
                        {recentRooms.length > 0 && (
                            <section className="space-y-2">
                                <h2 className="font-semibold">Data rooms you opened</h2>
                                <ul className="divide-y rounded-xl border text-sm">
                                    {recentRooms.map((r) => (
                                        <li key={r.slug} className="flex items-center gap-3 p-3">
                                            <Link className="flex-1 hover:underline" href={route('investing.pitches.data-room', r.slug)}>
                                                {r.name}
                                            </Link>
                                            <span className="text-muted-foreground">NDA signed {r.acceptedOn}</span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
