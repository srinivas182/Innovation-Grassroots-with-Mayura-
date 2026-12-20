import { Head, Link } from '@inertiajs/react';

import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

export interface StoryCard {
    slug: string;
    kind: string;
    kindLabel: string;
    title: string;
    summary: string;
    publishedOn: string | null;
    venture: string | null;
}

export function StoryCards({ stories }: { stories: StoryCard[] }) {
    return (
        <ul className="grid gap-4 md:grid-cols-2">
            {stories.map((s) => (
                <li key={s.slug} className="bg-card hover:border-primary/50 relative space-y-1 rounded-xl border p-4 transition">
                    <p className="text-primary text-xs font-semibold">
                        {s.kindLabel}
                        {s.venture && ` · ${s.venture}`}
                    </p>
                    <Link
                        href={`/stories/${s.slug}`}
                        className="block text-lg font-semibold after:absolute after:inset-0 after:rounded-xl after:content-['']"
                    >
                        {s.title}
                    </Link>
                    <p className="text-muted-foreground text-sm">{s.summary}</p>
                    {s.publishedOn && <p className="text-muted-foreground text-xs">{s.publishedOn}</p>}
                </li>
            ))}
        </ul>
    );
}

/** S7-D1 Founder stories, podcast episodes and articles. */
export default function Stories({ stories, kind, kinds }: { stories: StoryCard[]; kind: string | null; kinds: Record<string, string> }) {
    return (
        <PublicLayout>
            <Head title="Stories" />
            <div className="mx-auto max-w-5xl space-y-6 px-4 py-10 md:py-14">
                <h1 className="font-display text-4xl font-semibold">Founder stories</h1>
                <nav className="flex flex-wrap gap-2 text-sm" aria-label="Filter">
                    {[['', 'Everything'] as const, ...Object.entries(kinds)].map(([k, label]) => (
                        <Link
                            key={k}
                            href={k ? `/stories?kind=${k}` : '/stories'}
                            className={cn('rounded-full border px-3 py-1', (kind ?? '') === k && 'bg-primary text-primary-foreground')}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                {stories.length === 0 ? <p className="text-sm">Nothing published yet.</p> : <StoryCards stories={stories} />}
            </div>
        </PublicLayout>
    );
}
