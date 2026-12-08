import { Head } from '@inertiajs/react';

import PublicLayout from '@/layouts/public-layout';

import { StoryCards, type StoryCard } from './stories';

interface Props {
    venture: {
        name: string;
        tagline: string | null;
        description: string | null;
        sector: string | null;
        province: string | null;
        stage: string;
        founded: number | null;
        website: string | null;
        checkedRounds: number;
        exit: string | null;
    };
    stories: StoryCard[];
}

/** S7-D1 The public page of a live venture. No pitch, data room or amounts. */
export default function Startup({ venture, stories }: Props) {
    const facts = [
        ['Sector', venture.sector],
        ['Province', venture.province],
        ['Stage', venture.stage],
        ['Founded', venture.founded ? String(venture.founded) : null],
        ['Funding rounds checked by our team', venture.checkedRounds > 0 ? String(venture.checkedRounds) : null],
        ['Exit', venture.exit],
    ].filter((f): f is [string, string] => f[1] !== null);

    return (
        <PublicLayout>
            <Head title={venture.name} />
            <div className="mx-auto max-w-3xl space-y-6 px-4 py-10 md:py-14">
                <header className="space-y-2">
                    <h1 className="font-display text-4xl font-semibold">{venture.name}</h1>
                    {venture.tagline && <p className="text-muted-foreground text-lg">{venture.tagline}</p>}
                    {venture.website && (
                        <a className="text-sm underline" href={venture.website} rel="noopener nofollow" target="_blank">
                            {venture.website}
                        </a>
                    )}
                </header>
                <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
                    {facts.map(([k, v]) => (
                        <div key={k} className="bg-card rounded-xl border p-3">
                            <dt className="text-muted-foreground text-xs">{k}</dt>
                            <dd className="font-medium">{v}</dd>
                        </div>
                    ))}
                </dl>
                {venture.description && <p className="whitespace-pre-line">{venture.description}</p>}
                {stories.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-xl font-semibold">Stories</h2>
                        <StoryCards stories={stories} />
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
