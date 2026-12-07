import { Head, router, useForm } from '@inertiajs/react';

import { type ProviderCardData } from '@/components/providers/provider-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Pending extends ProviderCardData {
    owner: string;
    email: string;
    professionalBody: string | null;
    membershipNumber: string | null;
    proof: string | null;
    note: string | null;
}

function Row({ p }: { p: Pending }) {
    const form = useForm({ note: '' });
    return (
        <article className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            <p className="font-semibold">
                {p.businessName} · {p.owner} ({p.email})
            </p>
            <p>
                {p.professionalBody ? `${p.professionalBody} ${p.membershipNumber}` : 'No professional body given'} ·{' '}
                {p.proof ? (
                    <a className="underline" href={p.proof}>
                        Open proof
                    </a>
                ) : (
                    'No proof'
                )}
            </p>
            <p className="text-muted-foreground">Check the membership number with the professional body before verifying.</p>
            <div className="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    onClick={() => router.post(route('ecosystem.providers.verify', p.slug), { decision: 'verify' }, { preserveScroll: true })}
                >
                    Credentials checked
                </Button>
                <Input className="max-w-72" placeholder="What to fix" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() =>
                        router.post(
                            route('ecosystem.providers.verify', p.slug),
                            { decision: 'reject', note: form.data.note },
                            { preserveScroll: true },
                        )
                    }
                >
                    Send back
                </Button>
            </div>
        </article>
    );
}

/** S6-D1 Staff check provider credentials. */
export default function AdminProviders({ pending, listed }: { pending: Pending[]; listed: number }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Providers', href: '/admin/providers' }]}>
            <Head title="Provider checks" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Back office" title="Provider checks" description={`${pending.length} waiting · ${listed} checked`} />
                {pending.length === 0 && <p className="text-muted-foreground text-sm">Nothing waiting.</p>}
                {pending.map((p) => (
                    <Row key={p.slug} p={p} />
                ))}
            </div>
        </AppLayout>
    );
}
