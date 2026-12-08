import { Head, Link } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';

interface Props {
    ventures: { name: string; slug: string; tagline: string | null; sector: string | null; province: string | null }[];
    currencies: string[];
}

/** S9-C2 Diaspora showcase: checked ventures chosen for South Africans and others investing from abroad. */
export default function Diaspora({ ventures, currencies }: Props) {
    return (
        <PublicLayout>
            <Head title="Invest in South African ventures from abroad" />
            <div className="mx-auto max-w-5xl space-y-8 px-4 py-10 md:py-14">
                <header className="max-w-3xl space-y-3">
                    <p className="text-primary text-sm font-semibold">Diaspora investors</p>
                    <h1 className="font-display text-4xl font-semibold">Back South African founders from wherever you live</h1>
                    <p className="text-muted-foreground text-lg">
                        Every venture here was approved by its mentor and checked by our team. As an investor you see amounts in{' '}
                        {currencies.join(', ')} beside the rand.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild>
                            <Link href="/register">Join as an investor</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href="/diaspora/exchange-control">Exchange-control guidance</Link>
                        </Button>
                    </div>
                </header>
                {ventures.length === 0 ? (
                    <p className="text-sm">The first showcase is being chosen.</p>
                ) : (
                    <ul className="grid gap-4 md:grid-cols-3">
                        {ventures.map((v) => (
                            <li key={v.slug} className="bg-card space-y-1 rounded-xl border p-4">
                                <Link href={`/startups/${v.slug}`} className="font-semibold">
                                    {v.name}
                                </Link>
                                <p className="text-primary text-xs">{[v.sector, v.province].filter(Boolean).join(' · ')}</p>
                                {v.tagline && <p className="text-muted-foreground text-sm">{v.tagline}</p>}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </PublicLayout>
    );
}
