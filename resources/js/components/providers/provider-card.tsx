import { Link } from '@inertiajs/react';
import { BadgeCheck, Star } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { label } from '@/lib/labels';

export interface ProviderCardData {
    slug: string;
    businessName: string;
    summary: string;
    specialisms: string[];
    provinces: string[];
    remote: boolean;
    priceGuide: string;
    perk: string | null;
    verified: boolean;
    rating: number | null;
    reviews: number;
}

/** A provider in the marketplace. */
export function ProviderCard({
    provider: p,
    specialisms,
    showSummary = true,
}: {
    provider: ProviderCardData;
    specialisms: Record<string, string>;
    showSummary?: boolean;
}) {
    return (
        <article className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <Link href={`/providers/${p.slug}`} className="flex-1 font-semibold hover:underline">
                    {p.businessName}
                </Link>
                {p.verified && (
                    <span className="inline-flex items-center gap-1 text-xs text-emerald-700 dark:text-emerald-300">
                        <BadgeCheck className="size-3.5" /> Credentials checked
                    </span>
                )}
            </div>
            {showSummary && <p className="text-muted-foreground">{p.summary}</p>}
            <div className="flex flex-wrap gap-1.5 text-xs">
                {p.specialisms.map((s) => (
                    <Badge key={s} variant="secondary">
                        {specialisms[s] ?? s}
                    </Badge>
                ))}
                {/* QA GE-032 Where they work, not only whether they work remotely. */}
                {p.provinces.map((pr) => (
                    <Badge key={pr} variant="neutral">
                        {label(pr)}
                    </Badge>
                ))}
                {p.remote && <Badge variant="neutral">Works remotely</Badge>}
            </div>
            <p>{p.priceGuide}</p>
            {p.perk && (
                <p className="rounded bg-emerald-50 px-2 py-1 text-xs text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                    Perk for founders here: {p.perk}
                </p>
            )}
            <p className="text-muted-foreground inline-flex items-center gap-1 text-xs">
                <Star className="size-3.5" />
                {p.rating !== null ? `${p.rating} from ${p.reviews} review${p.reviews === 1 ? '' : 's'}` : 'No reviews yet'}
            </p>
        </article>
    );
}
