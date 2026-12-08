import { Head, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

/** S9-C1 Syndicate set-up (IN-15). Only reachable when syndicates are switched on in Phase 2. */
export default function SyndicateSetup({ ventures, pooledMoney }: { ventures: { id: number; name: string }[]; pooledMoney: string }) {
    const form = useForm({ venture_id: '', target: '', minimum_ticket: '', carry_percent: '0', terms: '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'Set up a syndicate', href: '/investor/syndicates/new' }]}>
            <Head title="Set up a syndicate" />
            <div className="mx-auto w-full max-w-2xl space-y-4 p-4 text-sm md:p-6">
                <PageHeader eyebrow="Phase 2" title="Set up a syndicate" description={pooledMoney} />
                <label className="block space-y-1">
                    <span>Venture</span>
                    <select
                        className="border-input bg-background h-11 w-full rounded-md border px-3"
                        value={form.data.venture_id}
                        onChange={(e) => form.setData('venture_id', e.target.value)}
                    >
                        <option value="">Choose</option>
                        {ventures.map((v) => (
                            <option key={v.id} value={v.id}>
                                {v.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.venture_id} />
                </label>
                <div className="grid gap-3 sm:grid-cols-3">
                    {(
                        [
                            ['target', 'Target (R)'],
                            ['minimum_ticket', 'Minimum ticket (R)'],
                            ['carry_percent', 'Carry (%)'],
                        ] as const
                    ).map(([k, label]) => (
                        <label key={k} className="space-y-1">
                            <span>{label}</span>
                            <Input type="number" value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
                            <InputError message={form.errors[k]} />
                        </label>
                    ))}
                </div>
                <label className="block space-y-1">
                    <span>Terms</span>
                    <Textarea rows={4} value={form.data.terms} onChange={(e) => form.setData('terms', e.target.value)} />
                </label>
                <Button onClick={() => form.post(route('investing.syndicates.store'))}>Save as a draft</Button>
            </div>
        </AppLayout>
    );
}
