import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import { rand } from '@/components/investing/update-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

interface Exit {
    id: number;
    venture: string;
    slug: string;
    kind: string;
    on: string;
    value: number | null;
    details: string;
    status: string;
    recordedBy: string | null;
    note: string | null;
}

/** S7-C2 Staff check exits before they show on portfolios. */
export default function AdminExits({ exits }: { exits: Exit[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Exits', href: '/admin/exits' }]}>
            <Head title="Exits" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Back office"
                    title="Exits"
                    description="Confirm the exit with the founders and, where possible, the buyer or a document. Confirmed exits show on portfolios and the founders are invited to mentor and invest."
                />
                {exits.length === 0 && <p className="text-muted-foreground text-sm">No exits recorded.</p>}
                {exits.map((e) => (
                    <ExitCard key={e.id} exit={e} />
                ))}
            </div>
        </AppLayout>
    );
}

function ExitCard({ exit }: { exit: Exit }) {
    const [note, setNote] = useState('');
    const decide = (decision: 'checked' | 'rejected') =>
        router.post(route('investing.admin.exits.decide', exit.id), { decision, note }, { preserveScroll: true });

    return (
        <article className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="flex-1 font-semibold">{exit.venture}</h2>
                <Badge variant={exit.status === 'checked' ? 'success' : exit.status === 'rejected' ? 'danger' : 'warning'}>{exit.status}</Badge>
            </div>
            <p>
                {exit.kind} on {exit.on}
                {exit.value !== null && ` · ${rand(exit.value)}`} · recorded by {exit.recordedBy ?? 'unknown'}
            </p>
            <p className="whitespace-pre-line">{exit.details}</p>
            {exit.note && <p className="text-muted-foreground">{exit.note}</p>}
            {exit.status === 'pending' && (
                <div className="space-y-2">
                    <Textarea rows={2} placeholder="Note (required to decline)" value={note} onChange={(e) => setNote(e.target.value)} />
                    <div className="flex gap-2">
                        <Button size="sm" onClick={() => decide('checked')}>
                            Confirm the exit
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => decide('rejected')}>
                            Not confirmed
                        </Button>
                    </div>
                </div>
            )}
        </article>
    );
}
