import { Head, Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** S8-C2 My deals (IB-10): everything I am buying or selling. */
export default function IdeaDeals({
    deals,
}: {
    deals: { id: number; idea: string; role: string; other: string | null; amount: number; commission: number; status: string; yourTurn: boolean }[];
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'My deals', href: '/idea-bank/deals' }]}>
            <Head title="My deals" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Idea Bank" title="My deals" />
                {deals.length === 0 && (
                    <div className="space-y-3 rounded-xl border border-dashed p-6 text-center text-sm">
                        <p className="font-medium">No deals yet</p>
                        <p className="text-muted-foreground">Offers you make on ideas, and offers made on yours, show up here.</p>
                        <Button asChild size="sm">
                            <Link href="/idea-bank">Browse the Idea Bank</Link>
                        </Button>
                    </div>
                )}
                <ul className={deals.length === 0 ? 'hidden' : 'divide-y rounded-xl border text-sm'}>
                    {deals.map((d) => (
                        <li key={d.id} className="flex flex-wrap items-center gap-3 p-3">
                            <Link className="flex-1 font-medium underline" href={`/idea-offers/${d.id}`}>
                                {d.idea}
                            </Link>
                            <span>{d.role}</span>
                            {d.other && <span className="text-muted-foreground">{d.other}</span>}
                            <span>
                                {rand(d.amount)} <span className="text-muted-foreground text-xs">+ {rand(d.commission)} commission</span>
                            </span>
                            {d.yourTurn && <Badge variant="warning">Your turn</Badge>}
                            <span className="text-muted-foreground text-xs">{d.status}</span>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
