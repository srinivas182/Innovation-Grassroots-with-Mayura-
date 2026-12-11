import { Head, Link } from '@inertiajs/react';

import { type Offer, OfferCard, type Track } from '@/components/mentorship/offer-card';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Row {
    id: number;
    name: string;
    headline: string | null;
    sectors: string[];
    offer: Offer | null;
    track: Track;
}

/** S19.2 Up to three mentors' offers side by side, before the team applies. */
export default function Compare({ mentors, max }: { mentors: Row[]; max: number }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Mentors', href: '/mentors' },
                { title: 'Compare', href: '/mentors/compare' },
            ]}
        >
            <Head title="Compare mentors" />
            <div className="space-y-4 p-4 md:p-6">
                <PageHeader
                    title="Compare mentors"
                    description={`Up to ${max} mentors side by side: what they put in, what they ask and how their teams have done.`}
                />
                {mentors.length === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        Choose mentors to compare in the{' '}
                        <Link href="/mentors" className="underline">
                            mentor directory
                        </Link>
                        .
                    </p>
                ) : (
                    <div className="grid gap-4 lg:grid-cols-3">
                        {mentors.map((m) => (
                            <div key={m.id} className="space-y-2">
                                <div>
                                    <Link href={`/mentors/${m.id}`} className="font-semibold hover:underline">
                                        {m.name}
                                    </Link>
                                    {m.headline && <p className="text-muted-foreground text-sm">{m.headline}</p>}
                                </div>
                                {m.offer ? (
                                    <OfferCard offer={m.offer} title="Offer" />
                                ) : (
                                    <p className="bg-card rounded-xl border p-4 text-sm">
                                        No published offer. Teams supported: {m.track.teams}; reached market: {m.track.reachedMarket}.
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
