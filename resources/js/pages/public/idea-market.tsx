import { Head, Link, router } from '@inertiajs/react';
import { Lightbulb, Lock, Search, ShieldCheck, Star } from 'lucide-react';
import { type FormEvent, useState } from 'react';

import { categoryLook, IdeaCard, type IdeaCardData } from '@/components/ideas/idea-card';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

interface Props {
    ideas: IdeaCardData[];
    featured: IdeaCardData[];
    categories: { slug: string; label: string; count: number }[];
    totals: { ideas: number; prototypes: number; sold: number };
    filters: { sector: string; kind: string; q: string };
    signedIn: boolean;
    commissionPercent: number;
}

/**
 * S55 The public idea marketplace. Anyone can browse; teasers only. Sellers' names and the full ideas stay private
 * until a buyer signs in, signs an NDA and unlocks the idea.
 */
export default function IdeaMarket({ ideas, featured, categories, totals, filters, signedIn, commissionPercent }: Props) {
    const [q, setQ] = useState(filters.q);
    const go = (next: Partial<Props['filters']>) =>
        router.get('/idea-market', { ...filters, ...next }, { preserveScroll: true, preserveState: true, replace: true });
    const search = (e: FormEvent) => {
        e.preventDefault();
        go({ q });
    };
    const browsing = filters.sector || filters.kind || filters.q;

    return (
        <PublicLayout>
            <Head title="Idea marketplace: buy and sell South African ideas" />
            <section className="bg-[#0b4f43] text-white">
                <div className="mx-auto grid max-w-6xl gap-8 px-4 py-12 md:grid-cols-[1.3fr_1fr] md:py-16">
                    <div className="space-y-5">
                        <p className="text-sm font-medium text-emerald-200">Idea Bank</p>
                        <h1 className="font-display text-4xl leading-tight font-semibold md:text-5xl">
                            Buy and sell South African ideas and prototypes
                        </h1>
                        <p className="max-w-xl text-lg text-emerald-50/90">
                            Innovators list ideas they have not built yet, and prototypes that already work. Companies, investors, mentors,
                            organisations and philanthropists buy or licence them.
                        </p>
                        <form onSubmit={search} className="flex max-w-xl gap-2" role="search">
                            <label htmlFor="q" className="sr-only">
                                Search ideas
                            </label>
                            <div className="relative flex-1">
                                <Search
                                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-500"
                                    aria-hidden="true"
                                />
                                <input
                                    id="q"
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Search: water, solar, spaza, farming…"
                                    className="h-12 w-full rounded-xl border-0 bg-white pr-3 pl-9 text-slate-900 placeholder:text-slate-500"
                                />
                            </div>
                            <Button type="submit" size="lg" className="h-12 bg-amber-400 text-amber-950 hover:bg-amber-300">
                                Search
                            </Button>
                        </form>
                    </div>
                    <dl className="grid grid-cols-3 gap-3 self-end md:grid-cols-1">
                        {[
                            [totals.ideas, 'ideas for sale'],
                            [totals.prototypes, 'working prototypes'],
                            [totals.sold, 'sold or licensed'],
                        ].map(([n, label]) => (
                            <div key={label} className="rounded-2xl bg-white/10 p-4">
                                <dt className="text-sm text-emerald-100">{label}</dt>
                                <dd className="font-display text-3xl font-semibold">{n}</dd>
                            </div>
                        ))}
                    </dl>
                </div>
            </section>

            <div className="mx-auto max-w-6xl space-y-10 px-4 py-10">
                <nav aria-label="Categories" className="space-y-3">
                    <div className="flex flex-wrap items-center gap-2">
                        {[
                            ['', 'Everything'],
                            ['idea', 'Ideas'],
                            ['prototype', 'Prototypes'],
                        ].map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => go({ kind: key })}
                                aria-pressed={filters.kind === key}
                                className={cn(
                                    'min-h-10 rounded-full border px-4 text-sm font-medium',
                                    filters.kind === key ? 'border-[#0b5f46] bg-[#0b5f46] text-white' : 'bg-background',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                    <div className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
                        <button
                            type="button"
                            onClick={() => go({ sector: '' })}
                            aria-pressed={!filters.sector}
                            className={cn('min-h-10 shrink-0 rounded-xl border px-3 text-sm', !filters.sector && 'border-[#0b5f46] font-semibold')}
                        >
                            All categories
                        </button>
                        {categories.map((c) => {
                            const [Icon, tone] = categoryLook(c.slug);
                            return (
                                <button
                                    key={c.slug}
                                    type="button"
                                    onClick={() => go({ sector: c.slug })}
                                    aria-pressed={filters.sector === c.slug}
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
                    </div>
                </nav>

                {!browsing && featured.length > 0 && (
                    <section aria-labelledby="featured" className="space-y-3">
                        <h2 id="featured" className="flex items-center gap-2 text-xl font-semibold">
                            <Star className="size-5 text-amber-500" aria-hidden="true" /> Featured
                        </h2>
                        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {featured.map((i) => (
                                <li key={i.slug}>
                                    <IdeaCard idea={i} href={`/idea-market/${i.slug}`} />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-labelledby="all" className="space-y-3">
                    <h2 id="all" className="text-xl font-semibold">
                        {browsing ? `${ideas.length} found` : 'Newest'}
                    </h2>
                    {ideas.length === 0 ? (
                        <p className="text-muted-foreground rounded-2xl border border-dashed p-8 text-center">
                            Nothing here yet. Try another category, or list your own idea.
                        </p>
                    ) : (
                        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {ideas.map((i) => (
                                <li key={i.slug}>
                                    <IdeaCard idea={i} href={`/idea-market/${i.slug}`} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="how" className="grid gap-4 md:grid-cols-3">
                    <h2 id="how" className="sr-only">
                        How it works
                    </h2>
                    {[
                        [
                            Lightbulb,
                            'Sell an idea',
                            'Pick a category, describe the problem and your idea, set a price and confirm it is yours. Your text is time-stamped.',
                        ],
                        [
                            Lock,
                            'Buy with an NDA',
                            'Read teasers for free. Sign a one-time non-disclosure agreement to unlock the full idea, then make an offer.',
                        ],
                        [
                            ShieldCheck,
                            'Pay safely',
                            `Money goes through an escrow partner, never through us. A ${commissionPercent}% commission, paid by the buyer, is shown before anyone signs.`,
                        ],
                    ].map(([Icon, title, text]) => {
                        const I = Icon as typeof Lightbulb;
                        return (
                            <div key={title as string} className="bg-card space-y-2 rounded-2xl border p-5">
                                <I className="size-6 text-[#0b5f46]" aria-hidden="true" />
                                <h3 className="font-semibold">{title as string}</h3>
                                <p className="text-muted-foreground text-sm">{text as string}</p>
                            </div>
                        );
                    })}
                </section>

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-amber-50 p-5 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                    <p className="font-medium">
                        {signedIn ? 'Open the Idea Bank to unlock ideas, or list one of your own.' : 'Join free to unlock ideas or list your own.'}
                    </p>
                    <div className="flex gap-2">
                        <Button asChild>
                            <Link href={signedIn ? '/idea-bank' : '/register'}>{signedIn ? 'Open the Idea Bank' : 'Join free'}</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={signedIn ? '/ideas' : '/login'}>{signedIn ? 'Sell an idea' : 'Sign in'}</Link>
                        </Button>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
