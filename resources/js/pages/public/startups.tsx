import { Head, Link } from '@inertiajs/react';

import { BRAND, PageHero } from '@/components/public/brand';
import PublicLayout from '@/layouts/public-layout';

const COVERS = [BRAND.sun, BRAND.berry, BRAND.sky, BRAND.leaf];

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]!.toUpperCase())
        .join('');
}

function sectorLabel(sector: string): string {
    const text = sector.replace(/_/g, ' ').toLowerCase();
    return text.charAt(0).toUpperCase() + text.slice(1);
}

/** S7-D1 Live ventures. S63 Coloured covers in the brand colours, the same colour for a venture every time. */
export default function Startups({ ventures }: { ventures: { name: string; slug: string; tagline: string | null; sector: string | null }[] }) {
    return (
        <PublicLayout>
            <Head title="Startups" />
            <PageHero kicker="Startups" title="South African startups">
                Ventures built with a vetted mentor and approved by Grassroots Enterprise HQ.
            </PageHero>
            <div className="mx-auto max-w-6xl px-4 py-10 md:px-6 md:py-14">
                {ventures.length === 0 && <p className="text-muted-foreground">The first approved ventures appear here soon.</p>}
                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {ventures.map((v) => {
                        const colour = COVERS[[...v.slug].reduce((n, c) => n + c.charCodeAt(0), 0) % COVERS.length];
                        return (
                            <li key={v.slug} className="bg-card overflow-hidden rounded-2xl border">
                                <div className="relative flex h-28 items-end p-4" style={{ background: colour }}>
                                    <svg className="absolute top-0 right-0 h-full w-40 opacity-30" viewBox="0 0 100 70" aria-hidden>
                                        <circle cx="80" cy="10" r="40" fill="#fff" />
                                    </svg>
                                    <span className="font-display relative flex size-12 items-center justify-center rounded-xl bg-white text-lg font-semibold text-[#10233a]">
                                        {initials(v.name)}
                                    </span>
                                </div>
                                <div className="space-y-1 p-4">
                                    <Link href={`/startups/${v.slug}`} className="font-display text-lg font-semibold">
                                        {v.name}
                                    </Link>
                                    {v.sector && <p className="text-primary text-xs font-medium">{sectorLabel(v.sector)}</p>}
                                    {v.tagline && <p className="text-muted-foreground text-sm">{v.tagline}</p>}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </PublicLayout>
    );
}
