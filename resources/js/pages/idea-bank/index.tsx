import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { type OpenChallenge, OpenChallenges } from '@/components/ideas/idea-bank-extras';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';

interface Card {
    slug: string;
    title: string;
    teaser: string;
    sector: string;
    deal: string;
    askingPrice: number | null;
    registeredOn: string | null;
    match: boolean;
    unlock: 'unlocked' | 'nda' | null;
    readiness?: string;
}

interface Props {
    buyer: boolean;
    plan: { key: string; price: number } | null;
    minor?: boolean;
    unlocksLeft: number;
    ideas: Card[];
    filters: { sector: string; deal: string };
    sectors: string[];
    deals: Record<string, string>;
    hasProfile: boolean;
    challenges?: OpenChallenge[];
}

const selectClass = 'border-input bg-background h-11 rounded-md border px-3 text-sm';
const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** S8-C2 Browse the Idea Bank (IB-03). Ideas matching the buyer's interests come first. */
export default function IdeaBankIndex({
    buyer,
    plan,
    minor = false,
    unlocksLeft,
    ideas,
    filters,
    sectors,
    deals,
    hasProfile,
    challenges = [],
}: Props) {
    // QA GE-007 The chosen filters stay shown while the list reloads.
    const [sector, setSector] = useState(filters.sector);
    const [deal, setDeal] = useState(filters.deal);
    const apply = (next: Partial<Props['filters']>) => {
        if (next.sector !== undefined) setSector(next.sector);
        if (next.deal !== undefined) setDeal(next.deal);
        router.get('/idea-bank', Object.fromEntries(Object.entries({ sector, deal, ...next }).filter(([, v]) => v !== '')), {
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Idea Bank', href: '/idea-bank' }]}>
            <Head title="Idea Bank" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Idea Bank"
                    title="Ideas from South African innovators"
                    description="Every idea is time-stamped. Read the teaser, sign an NDA to see the full idea, then make an offer."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href="/idea-bank/deals">My deals</Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href="/ideas">My ideas</Link>
                            </Button>
                        </div>
                    }
                />
                <OpenChallenges challenges={challenges} />
                {!buyer ? (
                    <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">{minor ? 'Buying ideas is for adults' : 'Become an idea buyer'}</h2>
                        {minor ? (
                            <p>
                                Idea buyers sign legal agreements, so membership is for people aged 18 and over. You can still register your own ideas
                                under{' '}
                                <Link href="/ideas" className="text-primary underline">
                                    My ideas
                                </Link>{' '}
                                and enter the open challenges above.
                            </p>
                        ) : (
                            <p>Browse every listed idea and unlock up to 5 a month with an NDA.</p>
                        )}
                        {plan && !minor && (
                            <Button asChild>
                                <Link href={`/billing/checkout/${plan.key}`}>Join for {rand(plan.price)} a month</Link>
                            </Button>
                        )}
                    </section>
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <span>{unlocksLeft} unlocks left this month</span>
                            <Link className="underline" href="/idea-bank/profile">
                                {hasProfile ? 'Your interests' : 'Tell us your interests'}
                            </Link>
                            <select aria-label="Sector" className={selectClass} value={sector} onChange={(e) => apply({ sector: e.target.value })}>
                                <option value="">All sectors</option>
                                {sectors.map((s) => (
                                    <option key={s} value={s}>
                                        {label(s)}
                                    </option>
                                ))}
                            </select>
                            <select aria-label="Deal" className={selectClass} value={deal} onChange={(e) => apply({ deal: e.target.value })}>
                                <option value="">All deal types</option>
                                {Object.entries(deals)
                                    .filter(([k]) => k !== 'either' && k !== 'team')
                                    .map(([k, l]) => (
                                        <option key={k} value={k}>
                                            {l}
                                        </option>
                                    ))}
                            </select>
                        </div>
                        {ideas.length === 0 && <p className="text-muted-foreground text-sm">No ideas match yet.</p>}
                        <ul className="grid gap-4 md:grid-cols-2">
                            {ideas.map((i) => (
                                <li
                                    key={i.slug}
                                    className="bg-card hover:border-primary/50 relative space-y-2 rounded-xl border p-4 text-sm transition"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link
                                            className="flex-1 text-base font-semibold after:absolute after:inset-0 after:rounded-xl after:content-['']"
                                            href={`/idea-bank/${i.slug}`}
                                        >
                                            {i.title}
                                        </Link>
                                        {i.match && <Badge variant="success">Matches your interests</Badge>}
                                        {i.unlock === 'unlocked' && <Badge variant="neutral">Unlocked</Badge>}
                                    </div>
                                    <p className="text-muted-foreground">{i.teaser}</p>
                                    <p className="text-xs">
                                        {label(i.sector)} · {i.deal}
                                        {i.readiness && ` · ${i.readiness}`}
                                        {i.askingPrice !== null && ` · asking ${rand(i.askingPrice)}`} · registered {i.registeredOn}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
