import { Head, Link } from '@inertiajs/react';
import { Gavel } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Row = { slug: string; title: string; organisation: string; phase: string; closes: string; scored: number; total: number };

export default function Judging({ challenges }: { challenges: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Judging', href: '/judging' }]}>
            <Head title="Judging" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Judge" title="Challenges you are judging" />
                {challenges.length === 0 ? (
                    <EmptyState
                        icon={Gavel}
                        title="Nothing to judge"
                        description="When an organisation adds you as a judge, the challenge appears here."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border text-sm">
                        {challenges.map((c) => (
                            <li key={c.slug} className="flex flex-wrap items-center gap-2 p-3">
                                <Link href={`/judging/${c.slug}`} className="flex-1 font-medium hover:underline">
                                    {c.title} <span className="text-muted-foreground font-normal">· {c.organisation}</span>
                                </Link>
                                <span className="text-muted-foreground text-xs">
                                    {c.scored} of {c.total} scored
                                </span>
                                <Badge variant={c.phase === 'judging' ? 'success' : 'neutral'}>
                                    {c.phase === 'judging' ? 'Scoring open' : c.phase}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
