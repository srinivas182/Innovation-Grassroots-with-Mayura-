import { Head, useForm } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

import { type SyndicateCard } from '../investing/syndicates';

type Row = SyndicateCard & { nominee: string | null; nomineeReference: string | null };
const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

function NomineeReference({ s }: { s: Row }) {
    const form = useForm({ nominee_reference: s.nomineeReference ?? '' });
    return (
        <form
            className="flex flex-wrap items-center gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(route('investing.admin.syndicates.nominee', s.slug), { preserveScroll: true });
            }}
        >
            <Input
                className="h-9 max-w-64"
                aria-label={`Nominee reference for ${s.name}`}
                placeholder={`${s.nominee ?? 'Nominee'} reference`}
                value={form.data.nominee_reference}
                onChange={(e) => form.setData('nominee_reference', e.target.value)}
            />
            <Button size="sm" variant="outline" type="submit" disabled={form.processing}>
                Save
            </Button>
        </form>
    );
}

/** S14.1 Every syndicate, its progress and the nominee partner's reference for its holding. */
export default function AdminSyndicates({ syndicates }: { syndicates: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Syndicates', href: '/admin/syndicates' }]}>
            <Head title="Syndicates" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Phase 2"
                    title="Syndicates"
                    description="Record the nominee partner's reference once it holds a syndicate's shares."
                />
                {syndicates.length === 0 && <p className="text-muted-foreground text-sm">No syndicates yet.</p>}
                <ul className="divide-y rounded-xl border">
                    {syndicates.map((s) => (
                        <li key={s.id} className="space-y-2 p-3 text-sm">
                            <div className="flex flex-wrap items-center gap-2">
                                <a className="flex-1 font-medium underline" href={`/syndicates/${s.slug}`}>
                                    {s.name}
                                </a>
                                <Badge variant={s.status === 'open' ? 'success' : 'neutral'}>{s.statusLabel}</Badge>
                            </div>
                            <p className="text-muted-foreground">
                                {s.venture} · led by {s.lead} · carry {s.carry} · {zar(s.committed)} of {zar(s.target)} committed · {zar(s.inEscrow)}{' '}
                                in escrow · {s.backers} backers
                            </p>
                            <NomineeReference s={s} />
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
