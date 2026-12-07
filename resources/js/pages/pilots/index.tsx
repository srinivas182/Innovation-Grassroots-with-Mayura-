import { Head, Link } from '@inertiajs/react';
import { Handshake } from 'lucide-react';

import { BriefCard, type BriefCardData } from '@/components/pilots/brief-card';
import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Mine {
    id: number;
    title: string;
    organisation: string;
    status: string;
    statusLabel: string;
    name: string;
}

/** S5-D1 Pilot briefs open to ventures, and the pilots you take part in. */
export default function PilotsIndex({ briefs, mine }: { briefs: BriefCardData[]; mine: Mine[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Pilots', href: '/pilots' }]}>
            <Head title="Pilots" />
            <div className="mx-auto w-full max-w-4xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Pilots"
                    title="Run a pilot with a corporate or municipality"
                    description="Organisations post problems they will pay to test a solution for. A finished pilot shows on your listing for investors."
                />
                {mine.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Your pilots</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {mine.map((p) => (
                                <li key={p.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <Link href={`/pilots/${p.id}`} className="flex-1 font-medium hover:underline">
                                        {p.title}
                                    </Link>
                                    <span className="text-muted-foreground">
                                        {p.organisation} · {p.name}
                                    </span>
                                    <Badge variant={p.status === 'invited' ? 'warning' : p.status === 'running' ? 'info' : 'neutral'}>
                                        {p.statusLabel}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                <section className="space-y-3">
                    <h2 className="font-semibold">Open briefs</h2>
                    {briefs.length === 0 ? (
                        <EmptyState
                            icon={Handshake}
                            title="No open briefs right now"
                            description="New briefs are posted by verified organisations."
                        />
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            {briefs.map((b) => (
                                <BriefCard key={b.slug} brief={b} />
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
