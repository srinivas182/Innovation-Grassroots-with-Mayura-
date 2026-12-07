import { Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';

export interface BriefCardData {
    slug: string;
    title: string;
    organisation: string;
    budget: number | null;
    durationWeeks: number;
    sector: string | null;
    province: string | null;
    closesOn: string;
    open: boolean;
}

export const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
export const pretty = (s: string) => s.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

/** A pilot brief in a list. */
export function BriefCard({ brief: b, extra }: { brief: BriefCardData; extra?: React.ReactNode }) {
    return (
        <article className="bg-card space-y-2 rounded-xl border p-4">
            <Link href={`/pilots/briefs/${b.slug}`} className="font-semibold hover:underline">
                {b.title}
            </Link>
            <p className="text-muted-foreground text-sm">{b.organisation}</p>
            <div className="flex flex-wrap gap-1.5 text-xs">
                {b.budget !== null && <Badge variant="secondary">Budget {zar(b.budget)}</Badge>}
                <Badge variant="secondary">{b.durationWeeks} weeks</Badge>
                {b.sector && <Badge variant="secondary">{pretty(b.sector)}</Badge>}
                {b.province && <Badge variant="secondary">{pretty(b.province)}</Badge>}
                <Badge variant={b.open ? 'info' : 'neutral'}>{b.open ? `Closes ${b.closesOn}` : 'Closed'}</Badge>
            </div>
            {extra}
        </article>
    );
}
