import { Head, Link, router, useForm } from '@inertiajs/react';
import { KeyRound, Search, SlidersHorizontal, Sparkles, Star } from 'lucide-react';
import { type FormEvent, useState } from 'react';

import { type OpenChallenge, OpenChallenges } from '@/components/ideas/idea-bank-extras';
import { categoryLook, IdeaCard, type IdeaCardData } from '@/components/ideas/idea-card';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

interface Props {
    browse: boolean;
    buyer: boolean;
    plan: { key: string; price: number } | null;
    minor?: boolean;
    unlocksLeft: number;
    unlockPrice: { cents: number; covered: boolean; reason: string | null };
    feesOn: boolean;
    forYou: IdeaCardData[];
    featured: IdeaCardData[];
    ideas: IdeaCardData[];
    categories: { slug: string; label: string; count: number }[];
    filters: { sector: string; deal: string; kind: string; q: string };
    deals: Record<string, string>;
    hasProfile: boolean;
    challenges?: OpenChallenge[];
}

const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/**
 * S8-C2, S55 The Idea Bank for buyers: ideas that fit you, featured ideas, every category, and unlocks.
 * Anyone in the ecosystem can buy: innovators, mentors, investors, organisations and philanthropists.
 */
export default function IdeaBankIndex(props: Props) {
    const {
        browse,
        buyer,
        plan,
        unlocksLeft,
        unlockPrice,
        feesOn,
        forYou,
        featured,
        ideas,
        categories,
        filters,
        deals,
        hasProfile,
        challenges = [],
    } = props;
    const [q, setQ] = useState(filters.q);
    const apply = (next: Partial<Props['filters']>) =>
        router.get('/idea-bank', Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v !== '')), {
            preserveScroll: true,
            replace: true,
        });
    const search = (e: FormEvent) => {
        e.preventDefault();
        apply({ q });
    };
    const browsing = filters.sector || filters.kind || filters.q || filters.deal;
    const extra = useForm({ quantity: 1 });

    return (
        <AppLayout breadcrumbs={[{ title: 'Idea Bank', href: '/idea-bank' }]}>
            <Head title="Idea Bank" />
            <div className="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Idea Bank"
                    title="Buy ideas and prototypes"
                    description="Read teasers for free. Sign an NDA to unlock the full idea, then make an offer. Every idea is time-stamped."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href="/idea-bank/deals">My deals</Link>
                            </Button>
                            <Button asChild>
                                <Link href="/ideas">Sell an idea</Link>
                            </Button>
                        </div>
                    }
                />

                {!browse ? (
                    <>
                        <OpenChallenges challenges={challenges} />
                        <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <h2 className="font-semibold">Buying ideas is for adults</h2>
                            <p>
                                Buyers sign legal agreements, so the Idea Bank is for people aged 18 and over. You can still register your own ideas
                                under{' '}
                                <Link href="/ideas" className="text-primary underline">
                                    My ideas
                                </Link>{' '}
                                and enter the open challenges above.
                            </p>
                        </section>
                    </>
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-3 rounded-2xl bg-emerald-50 p-4 text-sm text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-100">
                            <KeyRound className="size-5 shrink-0" aria-hidden="true" />
                            <p className="flex-1">
                                <span className="font-semibold">
                                    {unlocksLeft} {unlocksLeft === 1 ? 'unlock' : 'unlocks'} left
                                </span>
                                {buyer ? ' this month with your membership.' : feesOn ? '.' : ' this month, free during the pilot.'}{' '}
                                {feesOn && `Extra unlocks cost ${rand(unlockPrice.cents / 100)} each.`}
                            </p>
                            {feesOn && (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        extra.post('/idea-bank/unlocks');
                                    }}
                                >
                                    <Button size="sm" variant="outline" disabled={extra.processing}>
                                        Buy an unlock
                                    </Button>
                                </form>
                            )}
                            {!buyer && plan && feesOn && (
                                <Button asChild size="sm">
                                    <Link href={`/billing/checkout/${plan.key}`}>Membership: 5 a month for {rand(plan.price)}</Link>
                                </Button>
                            )}
                        </div>

                        <form onSubmit={search} role="search" className="flex flex-wrap gap-2">
                            <label htmlFor="q" className="sr-only">
                                Search ideas
                            </label>
                            <div className="relative min-w-60 flex-1">
                                <Search
                                    className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                                    aria-hidden="true"
                                />
                                <input
                                    id="q"
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Search ideas"
                                    className="border-input bg-background h-11 w-full rounded-xl border pr-3 pl-9 text-sm"
                                />
                            </div>
                            <select
                                aria-label="How it is sold"
                                className="border-input bg-background h-11 rounded-xl border px-3 text-sm"
                                value={filters.deal}
                                onChange={(e) => apply({ deal: e.target.value })}
                            >
                                <option value="">Sale or licence</option>
                                {Object.entries(deals)
                                    .filter(([k]) => k !== 'either' && k !== 'team')
                                    .map(([k, l]) => (
                                        <option key={k} value={k}>
                                            {l}
                                        </option>
                                    ))}
                            </select>
                            <Button type="submit">Search</Button>
                        </form>

                        <div className="flex flex-wrap gap-2">
                            {[
                                ['', 'Everything'],
                                ['idea', 'Ideas'],
                                ['prototype', 'Prototypes'],
                            ].map(([key, l]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={filters.kind === key}
                                    onClick={() => apply({ kind: key })}
                                    className={cn(
                                        'min-h-10 rounded-full border px-4 text-sm font-medium',
                                        filters.kind === key ? 'border-[#0b5f46] bg-[#0b5f46] text-white' : 'bg-background',
                                    )}
                                >
                                    {l}
                                </button>
                            ))}
                        </div>
                        <nav aria-label="Categories" className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
                            <button
                                type="button"
                                aria-pressed={!filters.sector}
                                onClick={() => apply({ sector: '' })}
                                className={cn(
                                    'min-h-10 shrink-0 rounded-xl border px-3 text-sm',
                                    !filters.sector && 'border-[#0b5f46] font-semibold',
                                )}
                            >
                                All categories
                            </button>
                            {categories
                                .filter((c) => c.count > 0)
                                .map((c) => {
                                    const [Icon, tone] = categoryLook(c.slug);
                                    return (
                                        <button
                                            key={c.slug}
                                            type="button"
                                            aria-pressed={filters.sector === c.slug}
                                            onClick={() => apply({ sector: c.slug })}
                                            className={cn(
                                                'inline-flex min-h-10 shrink-0 items-center gap-2 rounded-xl px-3 text-sm',
                                                tone,
                                                filters.sector === c.slug && 'ring-2 ring-[#0b5f46]',
                                            )}
                                        >
                                            <Icon className="size-4" aria-hidden="true" /> {c.label} <span className="opacity-70">{c.count}</span>
                                        </button>
                                    );
                                })}
                        </nav>

                        {!browsing && (
                            <section aria-labelledby="for-you" className="space-y-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 id="for-you" className="flex flex-1 items-center gap-2 text-lg font-semibold">
                                        <Sparkles className="size-5 text-emerald-600" aria-hidden="true" /> For you
                                    </h2>
                                    <Button asChild size="sm" variant="outline">
                                        <Link href="/idea-bank/profile">
                                            <SlidersHorizontal className="size-4" />{' '}
                                            {hasProfile ? 'Change what I look for' : 'Tell us what you look for'}
                                        </Link>
                                    </Button>
                                </div>
                                {!hasProfile ? (
                                    <p className="text-muted-foreground rounded-2xl border border-dashed p-5 text-sm">
                                        Pick the sectors, ideas or prototypes, deal types and budget you want. Ideas that fit show here first, with
                                        the reasons.
                                    </p>
                                ) : forYou.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">Nothing fits yet. New ideas that fit will show here.</p>
                                ) : (
                                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                        {forYou.map((i) => (
                                            <li key={i.slug}>
                                                <IdeaCard idea={i} href={`/idea-bank/${i.slug}`} />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        )}

                        {!browsing && featured.length > 0 && (
                            <section aria-labelledby="featured" className="space-y-3">
                                <h2 id="featured" className="flex items-center gap-2 text-lg font-semibold">
                                    <Star className="size-5 text-amber-500" aria-hidden="true" /> Featured
                                </h2>
                                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    {featured.map((i) => (
                                        <li key={i.slug}>
                                            <IdeaCard idea={i} href={`/idea-bank/${i.slug}`} />
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}

                        <section aria-labelledby="all" className="space-y-3">
                            <h2 id="all" className="text-lg font-semibold">
                                {browsing ? `${ideas.length} found` : 'All ideas and prototypes'}
                            </h2>
                            {ideas.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No ideas match yet.</p>
                            ) : (
                                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    {ideas.map((i) => (
                                        <li key={i.slug}>
                                            <IdeaCard idea={i} href={`/idea-bank/${i.slug}`} />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                        <OpenChallenges challenges={challenges} />
                    </>
                )}
            </div>
        </AppLayout>
    );
}
