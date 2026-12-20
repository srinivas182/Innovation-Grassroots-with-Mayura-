import { Head, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S14.1 A qualifying lead opens a syndicate for one listed venture. */
export default function SyndicateSetup({
    ventures,
    maxCarry,
    minimum,
    nominee,
    escrow,
    prefill,
}: {
    ventures: { id: number; name: string }[];
    maxCarry: number;
    minimum: number;
    nominee: string | null;
    escrow: string | null;
    prefill: { venture_id?: string; target?: string; name?: string; club_proposal_id?: string };
}) {
    const form = useForm({
        name: prefill.name ?? '',
        venture_id: prefill.venture_id ?? '',
        target: prefill.target ?? '',
        minimum_ticket: String(minimum),
        carry_percent: '0',
        closes_at: '',
        terms: '',
        club_proposal_id: prefill.club_proposal_id ?? '',
        lead_amount: String(minimum),
        conflicts: '',
    });
    const field = (key: 'name' | 'target' | 'minimum_ticket' | 'carry_percent' | 'closes_at' | 'lead_amount', label: string, type = 'text') => (
        <div className="grid gap-1.5">
            <Label htmlFor={key}>{label}</Label>
            {type === 'date' ? (
                <DateInput id={key} value={String(form.data[key] ?? '')} onValue={(v) => form.setData(key, v)} />
            ) : (
                <Input id={key} type={type} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
            )}
            <InputError message={form.errors[key]} />
        </div>
    );

    return (
        <AppLayout breadcrumbs={[{ title: 'Lead a syndicate', href: '/investor/syndicates/new' }]}>
            <Head title="Lead a syndicate" />
            <form
                className="mx-auto w-full max-w-2xl space-y-4 p-4 text-sm md:p-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(route('investing.syndicates.store'));
                }}
            >
                <PageHeader
                    eyebrow="Investing"
                    title="Lead a syndicate"
                    description={`Backers pay ${escrow ?? 'the escrow partner'}; ${nominee ?? 'the nominee partner'} holds the shares for all of them in one account. Your carry is shown to everyone before they commit. No management fee.`}
                />
                {prefill.club_proposal_id && (
                    <p className="rounded-lg border p-3">From your club's passed vote. Members who voted yes are invited when you open it.</p>
                )}
                {field('name', 'Syndicate name')}
                <div className="grid gap-1.5">
                    <Label htmlFor="venture">Venture</Label>
                    <select
                        id="venture"
                        className={selectClass}
                        value={form.data.venture_id}
                        onChange={(e) => form.setData('venture_id', e.target.value)}
                    >
                        <option value="">Choose a listed venture</option>
                        {ventures.map((v) => (
                            <option key={v.id} value={v.id}>
                                {v.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.venture_id} />
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    {field('target', 'Target (rand)', 'number')}
                    {field('minimum_ticket', `Smallest backing (at least R${minimum})`, 'number')}
                    {field('carry_percent', `Your carry (% of the profit, at most ${maxCarry}%)`, 'number')}
                    {field('closes_at', 'Closes on', 'date')}
                    {field('lead_amount', 'What you will put in yourself (rand, at least the smallest backing)', 'number')}
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="conflicts">Conflicts of interest (shown to backers; write "None" if there are none)</Label>
                    <Textarea id="conflicts" rows={3} value={form.data.conflicts} onChange={(e) => form.setData('conflicts', e.target.value)} />
                    <InputError message={form.errors.conflicts} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="terms">Why you are backing this deal, and anything backers should know</Label>
                    <Textarea id="terms" rows={5} value={form.data.terms} onChange={(e) => form.setData('terms', e.target.value)} />
                </div>
                <Button type="submit" disabled={form.processing}>
                    Open to backers
                </Button>
            </form>
        </AppLayout>
    );
}
