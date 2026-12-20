import { Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { label } from '@/lib/labels';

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
export const pretty = (s: string) => label(s);

/** A pilot brief in a list. */
export function BriefCard({ brief: b, extra }: { brief: BriefCardData; extra?: React.ReactNode }) {
    return (
        <article className="bg-card hover:border-primary/50 relative space-y-2 rounded-xl border p-4 transition">
            <Link
                href={`/pilots/briefs/${b.slug}`}
                className="font-semibold after:absolute after:inset-0 after:rounded-xl after:content-[''] hover:underline"
            >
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
            {extra && <div className="relative z-10">{extra}</div>}
        </article>
    );
}
