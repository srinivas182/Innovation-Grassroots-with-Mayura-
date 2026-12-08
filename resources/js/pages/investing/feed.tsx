import { Head, router } from '@inertiajs/react';
import { SearchX } from 'lucide-react';

import { PitchCard, type PitchCardData } from '@/components/investing/pitch-card';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import { Pager, type Paginated } from '@/components/ui/pager';
import AppLayout from '@/layouts/app-layout';

type Filters = Partial<Record<'sector' | 'stage' | 'province' | 'deal_type' | 'raise' | 'watching' | 'showcase', string>>;

interface Props {
    pitches: Paginated<PitchCardData>;
    filters: Filters;
    options: {
        sectors: string[];
        provinces: { value: string; label: string }[];
        stages: string[];
        dealTypes: Record<string, string>;
        raise: Record<string, string>;
    };
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
const label = (s: string) => s.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

/** S5-C1 Pitch feed: listed ventures with filters and a watchlist. */
export default function Feed({ pitches, filters, options }: Props) {
    const apply = (key: keyof Filters, value: string) => {
        const next: Filters = { ...filters, [key]: value };
        if (!value) delete next[key];
        router.get('/investor/pitches', next, { preserveState: true, preserveScroll: true });
    };
    const field = (key: keyof Filters, title: string, choices: [string, string][]) => (
        <label className="space-y-1 text-sm">
            <span className="text-muted-foreground text-xs">{title}</span>
            <select className={selectClass} value={filters[key] ?? ''} onChange={(e) => apply(key, e.target.value)}>
                <option value="">Any</option>
                {choices.map(([value, text]) => (
                    <option key={value} value={value}>
                        {text}
                    </option>
                ))}
            </select>
        </label>
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Investing', href: '/investor' },
                { title: 'Pitches', href: '/investor/pitches' },
            ]}
        >
            <Head title="Pitches" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Investor"
                    title="Pitches"
                    description="Only ventures approved by their mentor and checked in due diligence are listed."
                />
                <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    {field(
                        'sector',
                        'Sector',
                        options.sectors.map((s) => [s, label(s)]),
                    )}
                    {field(
                        'stage',
                        'Stage',
                        options.stages.map((s) => [s, label(s)]),
                    )}
                    {field(
                        'province',
                        'Province',
                        options.provinces.map((p) => [p.value, p.label]),
                    )}
                    {field('deal_type', 'Deal type', Object.entries(options.dealTypes))}
                    {field('raise', 'Raise size', Object.entries(options.raise))}
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button
                        size="sm"
                        variant={filters.watching ? 'default' : 'outline'}
                        onClick={() => apply('watching', filters.watching ? '' : '1')}
                    >
                        Watchlist only
                    </Button>
                    <Button
                        size="sm"
                        variant={filters.showcase ? 'default' : 'outline'}
                        onClick={() => apply('showcase', filters.showcase ? '' : '1')}
                    >
                        Diaspora showcase
                    </Button>
                    {Object.keys(filters).length > 0 && (
                        <Button size="sm" variant="ghost" onClick={() => router.get('/investor/pitches')}>
                            Clear filters
                        </Button>
                    )}
                </div>
                {pitches.data.length === 0 ? (
                    <EmptyState
                        icon={SearchX}
                        title="No pitches match"
                        description="Try fewer filters. New ventures are listed as they pass due diligence."
                    />
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {pitches.data.map((p) => (
                            <PitchCard key={p.slug} pitch={p} />
                        ))}
                    </div>
                )}
                <Pager page={pitches} />
            </div>
        </AppLayout>
    );
}
