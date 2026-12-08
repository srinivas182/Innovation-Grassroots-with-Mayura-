import { Head, Link } from '@inertiajs/react';

import PublicLayout from '@/layouts/public-layout';

/** S7-D1 Live ventures. */
export default function Startups({ ventures }: { ventures: { name: string; slug: string; tagline: string | null; sector: string | null }[] }) {
    return (
        <PublicLayout>
            <Head title="Startups" />
            <div className="mx-auto max-w-5xl space-y-6 px-4 py-10 md:py-14">
                <h1 className="font-display text-4xl font-semibold">South African startups</h1>
                <ul className="grid gap-4 md:grid-cols-3">
                    {ventures.map((v) => (
                        <li key={v.slug} className="bg-card rounded-xl border p-4">
                            <Link href={`/startups/${v.slug}`} className="font-semibold">
                                {v.name}
                            </Link>
                            {v.sector && <p className="text-primary text-xs">{v.sector}</p>}
                            {v.tagline && <p className="text-muted-foreground text-sm">{v.tagline}</p>}
                        </li>
                    ))}
                </ul>
            </div>
        </PublicLayout>
    );
}
