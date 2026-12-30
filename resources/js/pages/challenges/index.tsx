import { Head, Link } from '@inertiajs/react';
import { Trophy } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import PublicLayout from '@/layouts/public-layout';

type Card = {
    slug: string;
    title: string;
    summary: string;
    organisation: string;
    prize: string;
    sponsor?: string | null;
    prizeValue: number | null;
    phase: string;
    opens: string;
    closes: string;
};

function Cards({ items }: { items: Card[] }) {
    return (
        <ul className="grid gap-4 md:grid-cols-2">
            {items.map((c) => (
                <li key={c.slug} className="bg-card space-y-2 rounded-2xl border p-5">
                    <div className="flex items-center gap-2">
                        <span className="text-muted-foreground flex-1 text-xs">{c.organisation}</span>
                        <Badge variant={c.phase === 'open' ? 'success' : c.phase === 'upcoming' ? 'info' : 'neutral'}>
                            {c.phase === 'open'
                                ? `Open until ${c.closes}`
                                : c.phase === 'upcoming'
                                  ? `Opens ${c.opens}`
                                  : c.phase === 'judging'
                                    ? 'Judging'
                                    : 'Winners announced'}
                        </Badge>
                    </div>
                    <Link href={`/challenges/${c.slug}`} className="font-display block text-xl font-semibold hover:underline">
                        {c.title}
                    </Link>
                    <p className="text-sm">{c.summary}</p>
                    <p className="flex items-center gap-1 text-sm font-medium">
                        <Trophy className="text-amber size-4" /> {c.prize}
                    </p>
                    {c.sponsor && <p className="text-muted-foreground text-xs">Prize sponsored by {c.sponsor}</p>}
                </li>
            ))}
        </ul>
    );
}

export default function Challenges({ open, past }: { open: Card[]; past: Card[] }) {
    return (
        <PublicLayout appShell={{ title: 'Challenges', href: '/challenges' }}>
            <Head title="Innovation challenges" />
            <div className="mx-auto max-w-5xl space-y-10 px-4 py-10 md:py-14">
                <header className="max-w-2xl space-y-2">
                    <h1 className="font-display text-4xl font-semibold">Innovation challenges</h1>
                    <p className="text-lg">
                        Solve a real problem for a South African company or municipality. Winners get the prize, and a route to mentoring, a pilot or
                        investors.
                    </p>
                </header>
                {open.length === 0 ? <p className="text-muted-foreground">No open challenges right now. Check back soon.</p> : <Cards items={open} />}
                {past.length > 0 && (
                    <section className="space-y-4">
                        <h2 className="font-display text-2xl font-semibold">Recent challenges</h2>
                        <Cards items={past} />
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
