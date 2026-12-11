import { useMoney } from '@/lib/money';
import { Link, router } from '@inertiajs/react';
import { BadgeCheck, Star } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export interface PitchCardData {
    slug: string;
    name: string;
    tagline: string | null;
    sector: string | null;
    stage: string;
    province: string | null;
    showcase?: boolean;
    dealType: string | null;
    amount: number | null;
    grade: string | null;
    listedOn: string | null;
    mentorApproved: boolean;
    passport?: string;
    watching: boolean;
    match: { met: number; of: number } | null;
}

const label = (s: string) => s.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

/** A listed venture in the investor feed. Only ventures that passed due diligence are shown. */
export function PitchCard({ pitch }: { pitch: PitchCardData }) {
    const zar = useMoney();
    return (
        <article className="bg-card flex flex-col gap-3 rounded-xl border p-4">
            <div className="flex items-start gap-2">
                <div className="min-w-0 flex-1">
                    <Link href={route('investing.pitches.show', pitch.slug)} className="font-semibold hover:underline">
                        {pitch.name}
                    </Link>
                    {pitch.tagline && <p className="text-muted-foreground line-clamp-2 text-sm">{pitch.tagline}</p>}
                </div>
                <Button
                    size="icon"
                    variant="ghost"
                    aria-label={pitch.watching ? `Stop watching ${pitch.name}` : `Watch ${pitch.name}`}
                    aria-pressed={pitch.watching}
                    onClick={() => router.post(route('investing.pitches.watch', pitch.slug), {}, { preserveScroll: true })}
                >
                    <Star className={pitch.watching ? 'fill-amber-400 text-amber-500' : ''} />
                </Button>
            </div>
            <div className="flex flex-wrap gap-1.5 text-xs">
                {pitch.sector && <Badge variant="secondary">{pitch.sector}</Badge>}
                <Badge variant="secondary">{label(pitch.stage)}</Badge>
                {pitch.province && <Badge variant="secondary">{pitch.province}</Badge>}
                {pitch.showcase && <Badge variant="success">Diaspora showcase</Badge>}
                {pitch.grade && <Badge variant="outline">Risk grade {pitch.grade}</Badge>}
            </div>
            {pitch.passport && <p className="text-muted-foreground border-l-2 pl-2 text-xs">{pitch.passport}</p>}
            <dl className="grid grid-cols-2 gap-2 text-sm">
                <div>
                    <dt className="text-muted-foreground text-xs">Raising</dt>
                    <dd className="font-medium">{pitch.amount ? zar(pitch.amount) : 'Not stated'}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground text-xs">Deal</dt>
                    <dd className="font-medium">{pitch.dealType ?? 'Not stated'}</dd>
                </div>
            </dl>
            <div className="text-muted-foreground mt-auto flex flex-wrap items-center gap-3 text-xs">
                {pitch.mentorApproved && (
                    <span className="inline-flex items-center gap-1 text-emerald-700">
                        <BadgeCheck className="size-3.5" /> Mentor approved
                    </span>
                )}
                {pitch.match && (
                    <span>
                        Matches {pitch.match.met} of {pitch.match.of} of your preferences
                    </span>
                )}
                {pitch.listedOn && <span>Listed {pitch.listedOn}</span>}
            </div>
        </article>
    );
}
