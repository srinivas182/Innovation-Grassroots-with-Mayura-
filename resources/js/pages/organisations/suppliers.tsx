import { Head, router } from '@inertiajs/react';
import { SearchX } from 'lucide-react';

import { pretty } from '@/components/pilots/brief-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Pager, type Paginated } from '@/components/ui/pager';
import AppLayout from '@/layouts/app-layout';

interface Supplier {
    name: string;
    slug: string;
    tagline: string | null;
    sector: string | null;
    province: string | null;
    website: string | null;
    ready: boolean;
    done: number;
    total: number;
    bbbeeLevel: number | null;
    csd: string | null;
}

type Filters = Partial<Record<'sector' | 'province' | 'bbbee' | 'ready' | 'q', string>>;

interface Props {
    organisation: { slug: string; name: string };
    suppliers: Paginated<Supplier>;
    filters: Filters;
    options: { sectors: string[]; provinces: { value: string; label: string }[] };
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S5-D2 Supplier search for organisations. */
export default function Suppliers({ organisation, suppliers, filters, options }: Props) {
    const base = `/organisations/${organisation.slug}/suppliers`;
    const apply = (key: keyof Filters, value: string) => {
        const next: Filters = { ...filters, [key]: value };
        if (!value) delete next[key];
        router.get(base, next, { preserveState: true, preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: organisation.name, href: `/organisations/${organisation.slug}` },
                { title: 'Suppliers', href: base },
            ]}
        >
            <Head title={`Suppliers · ${organisation.name}`} />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={organisation.name}
                    title="Find suppliers"
                    description="Ventures with a supplier pack. Supplier ready means every document is uploaded and none has expired. Check tax PINs and CSD numbers with SARS and National Treasury before you contract."
                />
                <div className="grid gap-3 sm:grid-cols-4">
                    <label className="space-y-1 text-sm">
                        <span className="text-muted-foreground text-xs">Name</span>
                        <Input
                            defaultValue={filters.q ?? ''}
                            onKeyDown={(e) => e.key === 'Enter' && apply('q', e.currentTarget.value)}
                            placeholder="Search and press Enter"
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span className="text-muted-foreground text-xs">Sector</span>
                        <select className={selectClass} value={filters.sector ?? ''} onChange={(e) => apply('sector', e.target.value)}>
                            <option value="">Any</option>
                            {options.sectors.map((s) => (
                                <option key={s} value={s}>
                                    {pretty(s)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="space-y-1 text-sm">
                        <span className="text-muted-foreground text-xs">Province</span>
                        <select className={selectClass} value={filters.province ?? ''} onChange={(e) => apply('province', e.target.value)}>
                            <option value="">Any</option>
                            {options.provinces.map((p) => (
                                <option key={p.value} value={p.value}>
                                    {p.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="space-y-1 text-sm">
                        <span className="text-muted-foreground text-xs">B-BBEE level</span>
                        <select className={selectClass} value={filters.bbbee ?? ''} onChange={(e) => apply('bbbee', e.target.value)}>
                            <option value="">Any</option>
                            {[1, 2, 3, 4].map((n) => (
                                <option key={n} value={n}>
                                    Level {n}
                                    {n > 1 ? ' or better' : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
                <Button size="sm" variant={filters.ready ? 'default' : 'outline'} onClick={() => apply('ready', filters.ready ? '' : '1')}>
                    Supplier ready only
                </Button>
                {suppliers.data.length === 0 ? (
                    <EmptyState icon={SearchX} title="No suppliers match" description="Try fewer filters." />
                ) : (
                    <ul className="divide-y rounded-xl border text-sm">
                        {suppliers.data.map((s) => (
                            <li key={s.slug} className="flex flex-wrap items-center gap-3 p-3">
                                <div className="min-w-48 flex-1">
                                    <p className="font-semibold">{s.name}</p>
                                    <p className="text-muted-foreground text-xs">
                                        {[s.sector && pretty(s.sector), s.province && pretty(s.province), s.csd && `CSD ${s.csd}`]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </div>
                                {s.bbbeeLevel !== null && <Badge variant="info">B-BBEE level {s.bbbeeLevel}</Badge>}
                                {s.ready ? (
                                    <Badge variant="success">Supplier ready</Badge>
                                ) : (
                                    <Badge variant="neutral">
                                        {s.done} of {s.total} documents
                                    </Badge>
                                )}
                                {s.website && (
                                    <a className="text-xs underline" href={s.website} target="_blank" rel="noopener noreferrer">
                                        Website
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pager page={suppliers} />
            </div>
        </AppLayout>
    );
}
